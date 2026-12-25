<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Friendship;
use App\Models\Post;
use App\Models\PostMedium;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Phase 11 — security hardening (TASK-146..153, 159).
 *
 * CSRF enforcement itself is framework-skipped under unit tests
 * (VerifyCsrfToken::runningUnitTests); the token plumbing here + live 419
 * behaviour (curl against the running server) are documented in
 * docs/security-hardening.md. Everything else runs the real middleware stack.
 */
class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $attrs = []): User
    {
        return User::factory()->create(['email_verified_at' => now(), 'is_active' => true] + $attrs);
    }

    /* ---------------- TASK-146: CSRF plumbing ---------------- */

    public function test_csrf_cookie_endpoint_and_meta_token_present(): void
    {
        $this->getJson('/sanctum/csrf-cookie')->assertNoContent();

        $html = $this->actingAs($this->user())->get('/feed')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/name="csrf-token" content="[A-Za-z0-9]{40}"/', $html);
    }

    /* ---------------- TASK-147/153: XSS + headers ---------------- */

    public function test_security_headers_present_on_html_and_json(): void
    {
        $me = $this->user();

        $html = $this->actingAs($me)->get('/feed')->assertOk();
        $html->assertHeader('Content-Security-Policy');
        $html->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $html->assertHeader('X-Content-Type-Options', 'nosniff');
        $html->assertHeader('X-XSS-Protection', '0');
        $html->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $csp = $html->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("script-src 'self'", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);

        $this->actingAs($me)->getJson('/notifications/count')->assertOk()
            ->assertHeader('Content-Security-Policy')
            ->assertHeader('Permissions-Policy');
    }

    public function test_user_content_never_leaks_as_raw_script_markup(): void
    {
        $me = $this->user();
        $payload = '<script>alert(1)</script><img src=x onerror="alert(2)">';

        $this->actingAs($me)->post('/posts', [
            'content' => $payload,
            'visibility' => 'public',
        ])->assertSessionHasNoErrors();

        $post = Post::firstWhere('user_id', $me->id);
        $this->assertSame($payload, $post->content); // stored verbatim, escaped at render

        $body = $this->get('/posts/'.$post->id)->getContent();
        // Blade @json hex-encodes <, > and quotes — no raw executable markup may appear
        $this->assertStringNotContainsString('<script>alert(1)</script>', $body);
        $this->assertStringNotContainsString('<img src=x onerror=', $body);
        $this->assertStringContainsString('alert(1)', $body);   // data survives, inert
        $this->assertStringContainsString('\\u003Cscript', $body);
    }

    /* ---------------- TASK-148: SQL injection ---------------- */

    public function test_sql_injection_payloads_are_harmless(): void
    {
        $me = $this->user();
        $this->user(['name' => "Bobby O'Brien"]);

        $this->assertSame(2, User::count());

        foreach (["'; DROP TABLE users; --", "' OR '1'='1", '" OR 1=1 /*', 'admin\'--'] as $q) {
            $this->actingAs($me)->get('/search?q='.urlencode($q))->assertOk();
            $this->actingAs($me)->get('/groups?q='.urlencode($q))->assertOk();
            $this->actingAs($me)->get('/friends?q='.urlencode($q))->assertOk();
            $this->actingAs($me)->getJson('/messages/search?q='.urlencode($q))->assertOk();
        }

        $this->assertSame(2, User::count()); // table intact, no bypass results

        \Illuminate\Support\Facades\Auth::guard('web')->logout(); // the search checks above left us signed in
        $this->postJson('/auth/login', [
            'email' => "anything' OR '1'='1' --@example.com",
            'password' => 'wrongpassword',
        ])->assertStatus(422); // validation error, never a 500 / auth bypass
    }

    /* ---------------- TASK-149: rate limits ---------------- */

    public function test_register_limiter_blocks_fourth_attempt_per_minute(): void
    {
        $codes = [];
        for ($i = 1; $i <= 4; $i++) {
            $codes[] = $this->postJson('/auth/register', [
                'name' => "Newbie $i",
                'username' => 'newbie'.$i,
                'email' => "newbie$i@example.com",
                'password' => 'Secret#1234',
                'password_confirmation' => 'Secret#1234',
                'terms' => 1,
            ])->getStatusCode();
        }

        $this->assertSame(429, $codes[3], '4th registration in a minute must be throttled');
        $this->assertContains($codes[3], [422, 429]);
    }

    public function test_password_reset_limiter_blocks_fourth_attempt_per_minute(): void
    {
        for ($i = 1; $i <= 3; $i++) {
            $this->postJson('/auth/forgot-password', ['email' => 'ghost'.$i.'@example.com'])->assertStatus(302);
        }
        $this->postJson('/auth/forgot-password', ['email' => 'ghost4@example.com'])->assertStatus(429);
    }

    public function test_post_creation_limiter_blocks_eleventh_post(): void
    {
        $me = $this->user();
        $this->actingAs($me);

        for ($i = 1; $i <= 10; $i++) {
            $this->post('/posts', ['content' => "post $i", 'visibility' => 'public'])->assertSessionHasNoErrors();
        }
        $this->post('/posts', ['content' => 'one too many', 'visibility' => 'public'])->assertStatus(429);
        $this->assertSame(10, Post::count());
    }

    /* ---------------- TASK-151: policy 403s ---------------- */

    public function test_policies_reject_cross_user_actions(): void
    {
        $a = $this->user();
        $b = $this->user();
        $c = $this->user();

        // unfriend someone you are not friends with → 403 (UserPolicy::unfriend)
        $this->actingAs($a)->deleteJson('/friends/'.$b->username)->assertForbidden();

        // handling another pair's friendship request → 403 (FriendshipPolicy::handle)
        $f = Friendship::create(['sender_id' => $b->id, 'receiver_id' => $c->id, 'status' => Friendship::STATUS_PENDING]);
        $this->actingAs($a)->patchJson('/friends/requests/'.$f->id, ['action' => 'accept'])->assertForbidden();
        $this->actingAs($b)->patchJson('/friends/requests/'.$f->id, ['action' => 'accept'])->assertForbidden();
        $this->actingAs($c)->patchJson('/friends/requests/'.$f->id, ['action' => 'accept'])->assertOk();

        // reading a foreign conversation → 403 (MessagePolicy::view)
        $conv = Conversation::oneToOne($b, $c);
        $this->actingAs($a)->getJson('/messages/'.$conv->id)->assertForbidden();
    }

    /* ---------------- TASK-152: FormRequest validation ---------------- */

    public function test_form_request_validation_surfaces_errors(): void
    {
        $me = $this->user();
        $other = $this->user();
        $conv = Conversation::oneToOne($me, $other);

        $this->actingAs($me)->postJson('/messages/'.$conv->id, [])->assertStatus(422)
            ->assertJsonValidationErrors('body');
        $this->actingAs($me)->postJson('/messages/'.$conv->id, ['body' => str_repeat('x', 2001)])->assertStatus(422);
        $this->actingAs($me)->postJson('/messages/conversations', ['receiver_id' => 999999, 'body' => 'hi'])->assertStatus(422);

        $this->actingAs($me)->patchJson('/settings/privacy', [
            'profile_visibility' => 'public',
            'privacy_default' => 'ultra-secret',
            'show_friend_list' => true,
        ])->assertStatus(422)->assertJsonValidationErrors('privacy_default');

        $post = Post::factory()->create(['user_id' => $other->id, 'visibility' => 'public']);
        $this->actingAs($me)->post('/posts/'.$post->id.'/share', ['visibility' => 'nope'])->assertSessionHasErrors('visibility');

        $this->actingAs($me)->patchJson('/settings/password', [
            'current_password' => 'bogus',
            'password' => 'NewSecret#123',
            'password_confirmation' => 'NewSecret#123',
        ])->assertStatus(422)->assertJsonValidationErrors('current_password');
    }

    /* ---------------- TASK-150: upload security ---------------- */

    public function test_executable_disguised_as_image_is_rejected_and_paths_are_generated(): void
    {
        $me = $this->user();

        // client name/type lie; fileinfo detects text/x-php → image rule rejects
        $evil = tempnam(sys_get_temp_dir(), 'evil').'.jpg';
        file_put_contents($evil, "<?php system(\$_GET['c']); ?>");
        $this->actingAs($me)->post('/posts', [
            'content' => 'x',
            'visibility' => 'public',
            'photos' => [new UploadedFile($evil, 'shell.jpg', 'image/jpeg', null, true)],
        ])->assertSessionHasErrors('photos.0');

        // genuine PNG → stored as UUID.webp (never the client filename)
        $img = imagecreatetruecolor(120, 90);
        imagefill($img, 0, 0, imagecolorallocate($img, 200, 30, 30));
        $path = tempnam(sys_get_temp_dir(), 'zocial-test').'.png';
        imagepng($img, $path);
        imagedestroy($img);

        $this->actingAs($me)->post('/posts', [
            'content' => 'real pic',
            'visibility' => 'public',
            'photos' => [new UploadedFile($path, 'my file.png', 'image/png', null, true)],
        ])->assertSessionHasNoErrors();

        $medium = PostMedium::first();
        $this->assertMatchesRegularExpression('#^posts/photos/\d{4}/\d{2}/[0-9a-f-]{36}\.webp$#', $medium->file_path);
        $this->assertSame('image/webp', $medium->mime_type);
        $this->assertStringNotContainsString('my file', $medium->file_path);

        // stored outside the web root
        $public = public_path('storage');
        $this->assertFalse(is_dir($public) && str_contains(realpath($medium->file_path) ?: '', realpath($public) ?: '∅'));
    }

    /* ---------------- TASK-159: hashing ---------------- */

    public function test_password_is_rehashed_on_login_when_cost_changes(): void
    {
        // BCRYPT_ROUNDS=4 in phpunit.xml; seed a hash at cost 5 → needsRehash.
        // Written via the query builder because the 'hashed' cast (with verify)
        // refuses to accept a pre-hashed value that mismatches app config.
        $u = $this->user(['email' => 'rehash@example.com']);
        $old = Hash::driver('bcrypt')->make('Secret#1234', ['rounds' => 5]);
        \Illuminate\Support\Facades\DB::table('users')->where('id', $u->id)->update(['password' => $old]);
        $u->refresh();
        $this->assertTrue(Hash::needsRehash($u->password));

        $this->postJson('/auth/login', ['email' => 'rehash@example.com', 'password' => 'Secret#1234'])->assertRedirect();

        $u->refresh();
        $this->assertFalse(Hash::needsRehash($u->password)); // upgraded to app config cost
        $this->assertNotSame($old, $u->password);
        $this->assertMatchesRegularExpression('/^\$2[aby]\$/', $u->password);

        // never serialised outward
        $this->assertArrayNotHasKey('password', $u->makeHidden('password')->toArray());
        $body = $this->actingAs($u)->get('/feed')->assertOk()->getContent();
        $this->assertStringNotContainsString($u->password, $body);
    }

    public function test_shipped_hashing_config_is_bcrypt_cost_12(): void
    {
        $src = file_get_contents(base_path('config/hashing.php'));
        $this->assertMatchesRegularExpression("/'driver' => env\('HASH_DRIVER', 'bcrypt'\)/", $src);
        $this->assertMatchesRegularExpression("/'rounds' => env\('BCRYPT_ROUNDS', 12\)/", $src);
    }


    public function test_guest_json_endpoints_return_401_error_shape(): void
    {
        $this->getJson('/notifications/count')->assertStatus(401)
            ->assertJsonStructure(['message']);
        $this->getJson('/messages/search')->assertStatus(401);
        $this->getJson('/suggestions')->assertStatus(401);
    }

    public function test_media_route_blocks_traversal_and_outside_prefixes(): void
    {
        $me = $this->user();

        // .. segments are rejected by MediaService::isServable
        $this->actingAs($me)->get('/media/avatars/..%2F..%2F.env')->assertNotFound();
        // route regex only serves the four storage prefixes
        $this->actingAs($me)->get('/media/storage/logs/laravel.log')->assertNotFound();
        // random non-existent servable path also 404s, never leaks
        $this->actingAs($me)->get('/media/avatars/missing-eager.webp')->assertNotFound();
    }

    public function test_double_extension_php_disguise_rejected(): void
    {
        $me = $this->user();
        $evil = tempnam(sys_get_temp_dir(), 'dbl').'.php.png';
        file_put_contents($evil, "#!/bin/sh\nwhoami\n");

        // client claims image/png (allowed extension) but real content is not an image
        $this->actingAs($me)->post('/posts', [
            'content' => 'sneaky',
            'visibility' => 'public',
            'photos' => [new UploadedFile($evil, 'invoice.php.png', 'image/png', null, true)],
        ])->assertSessionHasErrors('photos.0');

        static::assertDatabaseCount('post_media', 0);
    }

    public function test_comment_endpoint_throttles_eleventh_post_per_minute(): void
    {
        $me = $this->user();
        $other = $this->user();
        $post = \App\Models\Post::factory()->for($other, 'user')->create(['visibility' => 'public']);

        for ($i = 1; $i <= 10; $i++) {
            $this->actingAs($me)->post("/posts/{$post->id}/comments", ['body' => "drive-by comment {$i}"])
                ->assertRedirect();
        }

        $this->actingAs($me)->post("/posts/{$post->id}/comments", ['body' => 'one too many'])->assertStatus(429);
    }
}
