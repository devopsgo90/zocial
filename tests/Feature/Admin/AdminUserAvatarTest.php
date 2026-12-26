<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Admin portal avatars. The public /media/{path} stream is web-guard
 * authenticated, so the portal serves profile art from its own host via
 * /user-media/{path} — owner-authenticated, reference-gated, and limited to
 * avatars//covers by the route pattern.
 */
class AdminUserAvatarTest extends TestCase
{
    use RefreshDatabase;

    private function loginOwner(): void
    {
        Storage::fake('media');
        config(['session.driver' => 'file']);

        $this->artisan('zocial:owner:provision', [
            '--email' => 'owner@example.com',
            '--name' => 'Portal Owner',
            '--password' => 'correct-horse-battery',
            '--without-2fa' => true,
        ])->assertExitCode(0);

        $this->call('POST', 'http://'.config('admin.domain').'/login', [
            'email' => 'owner@example.com',
            'password' => 'correct-horse-battery',
        ])->assertRedirect('/dashboard');
    }

    private function admin(string $method, string $path, array $data = []): TestResponse
    {
        return $this->call($method, 'http://'.config('admin.domain').$path, $data);
    }

    public function test_owner_page_payload_links_avatars_to_the_admin_host(): void
    {
        $this->loginOwner();

        User::factory()->create(['avatar_path' => 'avatars/u1.jpg']);

        $res = $this->admin('GET', '/users')->assertOk();

        // The page props ride in the <script data-page="app"> JSON tag.
        $dom = new \DOMDocument;
        @$dom->loadHTML((string) $res->getContent());
        $json = null;
        foreach ($dom->getElementsByTagName('script') as $script) {
            if ($script->hasAttribute('data-page')) {
                $json = $script->textContent;
                break;
            }
        }
        $page = json_decode((string) $json, true, 512, JSON_THROW_ON_ERROR);
        $avatar = $page['props']['users'][0]['avatar_url'] ?? null;

        $this->assertIsString($avatar);
        $this->assertStringContainsString('/user-media/avatars/u1.jpg', $avatar);
        $this->assertStringStartsWith('http://'.config('admin.domain'), $avatar);
    }

    public function test_avatar_streams_for_owner_with_safe_headers(): void
    {
        $this->loginOwner();

        $u = User::factory()->create(['username' => 'avatarowner']);
        $u->forceFill(['avatar_path' => 'avatars/a1.jpg'])->save();
        Storage::disk('media')->put('avatars/a1.jpg', "\xff\xd8\xff\xe0jpeg-bytes");

        $res = $this->admin('GET', '/user-media/avatars/a1.jpg');

        $res->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Disposition', 'inline');
        $this->assertStringStartsWith('image/', (string) $res->headers->get('Content-Type'));
    }

    public function test_unreferenced_and_out_of_prefix_paths_are_404(): void
    {
        $this->loginOwner();

        // File exists but no user references it (replaced upload / deleted account).
        Storage::disk('media')->put('avatars/gone.jpg', 'x');
        $this->admin('GET', '/user-media/avatars/gone.jpg')->assertNotFound();

        // Route pattern never accepts post media or traversal shapes.
        $this->admin('GET', '/user-media/posts/photos/x.jpg')->assertNotFound();
        $this->admin('GET', '/user-media/../../.env')->assertNotFound();

        // Referenced by a soft-deleted user? gate only checks existence of a
        // row (trashed rows still resolve) — same semantics as the public
        // profile-art branch; assert it stays consistent, not stricter.
        $ghost = User::factory()->create();
        $ghost->forceFill(['avatar_path' => 'avatars/ghost.jpg'])->save();
        Storage::disk('media')->put('avatars/ghost.jpg', 'x');
        $this->admin('GET', '/user-media/avatars/ghost.jpg')->assertOk();
    }

    public function test_guest_and_social_user_cannot_read_owner_stream(): void
    {
        $this->loginOwner();
        $u = User::factory()->create();
        $u->forceFill(['avatar_path' => 'avatars/x.jpg'])->save();
        Storage::disk('media')->put('avatars/x.jpg', 'x');

        // Guest (no owner session).
        $this->flushSession();
        Auth::guard('owner')->logout();
        $this->admin('GET', '/user-media/avatars/x.jpg')->assertRedirect('http://'.config('admin.domain').'/login');

        // Social user on the admin host is not an owner.
        $social = User::factory()->create(['email_verified_at' => now()]);
        $this->flushSession();
        $this->actingAs($social);
        $this->admin('GET', '/user-media/avatars/x.jpg')->assertRedirect();
    }
}
