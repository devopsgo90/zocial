<?php

namespace Tests\Feature\Admin;

use App\Models\Advertisement;
use App\Models\ContentModeration;
use App\Models\OwnerAccount;
use App\Models\Post;
use App\Models\PostMedium;
use App\Models\User;
use Database\Factories\PostFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * TASK-257 — the authorization matrix: EVERY admin-host route is probed as
 * {guest, social user, owner-authenticated-without-2FA, fully authenticated
 * owner}. Only the last column may reach the handler. The pre-login entry
 * routes (login / challenge / enroll, 4–6 of them) are the door itself:
 * they are asserted separately — no authenticated column may use them to
 * re-enter or leak state, and the full owner must get bounced to the
 * dashboard by the guest:owner stack.
 *
 * "Denied" = 401/403 or a redirect to the admin login URL. "Reached" =
 * anything else (200, a validation back-redirect, a post-auth 404 — all of
 * which prove the request passed the auth stack, which is what this matrix
 * governs; per-route payload success is covered by the feature suites and
 * the audit-coverage gate).
 */
class AdminAuthorizationMatrixTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'matrix-owner@example.com';

    private const PASSWORD = 'correct-horse-battery';

    /** Routes that exist precisely to authenticate — handled separately. */
    private const ENTRY_ROUTES = [
        'admin.login',
        'admin.login.attempt',
        'admin.2fa.challenge',
        'admin.2fa.challenge.store',
        'admin.2fa.enroll',
        'admin.2fa.enroll.store',
    ];

    private ?Advertisement $ad = null;

    private ?ContentModeration $mod = null;

    private ?PostMedium $medium = null;

    private User $socialUser;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
        config(['session.driver' => 'file']);

        $this->artisan('zocial:owner:provision', [
            '--email' => self::EMAIL,
            '--name' => 'Matrix Owner',
            '--password' => self::PASSWORD,
        ])->assertExitCode(0);

        $this->socialUser = User::factory()->create(['email_verified_at' => now()]);

        // Concrete targets for every bound parameter.
        $author = User::factory()->create(['email_verified_at' => now()]);
        $post = (new PostFactory)->create([
            'user_id' => $author->id,
            'content' => 'matrix flagged post',
            'visibility' => 'friends',
            'moderation_status' => 'flagged',
        ]);
        $this->medium = PostMedium::create([
            'post_id' => $post->id,
            'file_type' => 'photo',
            'file_path' => 'posts/photos/matrix.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => 1234,
        ]);
        $this->mod = ContentModeration::create([
            'moderatable_type' => Post::class,
            'moderatable_id' => $post->id,
            'status' => 'flagged',
            'categories' => ['harassment'],
            'risk_score' => 0.8,
            'decided_by_owner' => false,
        ]);
        $this->ad = Advertisement::create([
            'title' => 'Matrix ad',
            'format' => 'banner',
            'placement' => 'sidebar_banner',
            'media_path' => 'ads/matrix.webp',
            'mime_type' => 'image/webp',
            'file_size' => 16,
            'destination_url' => 'https://partner.example/x',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHour(),
            'is_active' => true,
        ]);
    }

    private function url(string $path): string
    {
        return 'http://'.config('admin.domain').$path;
    }

    /** @return list<array{name: string, method: string, path: string}> */
    private function protectedRoutes(): array
    {
        $out = [];

        foreach (Route::getRoutes() as $route) {
            if ($route->getDomain() !== (string) config('admin.domain')) {
                continue;
            }

            $name = (string) $route->getName();

            if ($name === '' || in_array($name, self::ENTRY_ROUTES, true)) {
                continue;
            }

            $method = collect($route->methods())->reject(fn (string $m): bool => $m === 'HEAD')->first();

            $uri = $route->uri();
            $uri = str_replace(
                ['{advertisement}', '{moderation}', '{medium}', '{user}', '{path}'],
                [$this->ad->id, $this->mod->id, $this->medium->id, $this->socialUser->id, 'avatars/probe.jpg'],
                $uri,
            );

            $out[] = ['name' => $name, 'method' => $method, 'path' => '/'.ltrim($uri, '/')];
        }

        $this->assertGreaterThanOrEqual(30, count($out), 'route scan looks empty — did the domain filter change?');

        return $out;
    }

    private function hit(array $route): TestResponse
    {
        $data = $route['method'] === 'POST' ? $this->postBody($route['name']) : [];

        return $this->call($route['method'], $this->url($route['path']), $data);
    }

    private function postBody(string $name): array
    {
        return match ($name) {
            'admin.users.suspend' => ['reason' => 'matrix probe', 'confirm' => 1],
            'admin.users.reactivate', 'admin.ads.status' => ['confirm' => 1],
            default => [],
        };
    }

    private function assertDenied(TestResponse $res, string $routeName, string $who): void
    {
        $redirect = $res->headers->get('location');

        $denied = in_array($res->getStatusCode(), [401, 403], true)
            || ($res->isRedirect() && $redirect !== null && str_contains($redirect, '/login'));

        $this->assertTrue($denied, "route {$routeName} was NOT denied for {$who} (status {$res->getStatusCode()}, location {$redirect})");
    }

    public function test_guest_is_denied_every_protected_admin_route(): void
    {
        foreach ($this->protectedRoutes() as $route) {
            $this->assertDenied($this->hit($route), $route['name'], 'guest');
        }
    }

    public function test_authenticated_social_user_is_denied_every_protected_admin_route(): void
    {
        $this->actingAs($this->socialUser); // web guard — never an owner

        foreach ($this->protectedRoutes() as $route) {
            $res = $this->hit($route);
            $this->assertDenied($res, $route['name'], 'social user');
        }

        $this->assertAuthenticatedAs($this->socialUser); // session untouched by the probes
    }

    public function test_owner_without_verified_2fa_is_denied_every_protected_admin_route(): void
    {
        $owner = OwnerAccount::where('email', self::EMAIL)->firstOrFail();
        $this->assertNotNull($owner->two_factor_secret);

        // Guard-authenticated but the session carries no owner_2fa_verified_at
        // marker: EnsureOwner must fail closed on every protected route.
        Auth::guard('owner')->login($owner);

        foreach ($this->protectedRoutes() as $route) {
            $res = $this->hit($route);
            $this->assertDenied($res, $route['name'], 'owner w/o 2FA');
        }
    }

    public function test_full_owner_reaches_every_protected_admin_route(): void
    {
        $this->loginFullOwner();

        foreach ($this->protectedRoutes() as $route) {
            if ($route['name'] === 'admin.logout') {
                continue; // its success IS a redirect to login — covered by OwnerLoginTest
            }

            $res = $this->hit($route);
            $redirect = $res->headers->get('location');

            $blocked = in_array($res->getStatusCode(), [401, 403], true)
                || ($res->isRedirect() && $redirect !== null && str_contains($redirect, '/login'));

            $this->assertFalse($blocked, "route {$route['name']} blocked the authenticated owner (status {$res->getStatusCode()}, location {$redirect})");
        }

        // logout as the final step: succeeds and ends the session.
        $this->post($this->url('/logout'))->assertRedirect();
        $this->assertGuest('owner');
    }

    public function test_entry_routes_never_serve_authenticated_columns(): void
    {
        $this->loginFullOwner();

        // An authenticated owner hitting the door routes is bounced away by
        // guest:owner — the login form must not render (no double-entry UI,
        // no captcha/session leak).
        foreach (['/login', '/2fa/challenge', '/2fa/enroll'] as $path) {
            $res = $this->get($this->url($path));
            $this->assertTrue($res->isRedirect(), "{$path} must bounce an authenticated owner");
            $this->assertStringContainsString('/dashboard', (string) $res->headers->get('location'));
        }

        // Guests DO see the login page (that is the door) but never the
        // challenge/enroll pages without a pending session.
        Auth::guard('owner')->logout();
        $this->get($this->url('/login'))->assertOk();
        $this->get($this->url('/2fa/challenge'))->assertRedirect($this->url('/login'));
        $this->get($this->url('/2fa/enroll'))->assertRedirect($this->url('/login'));
    }

    private function loginFullOwner(): void
    {
        $this->post($this->url('/login'), [
            'email' => self::EMAIL,
            'password' => self::PASSWORD,
        ], [], [], [], ['REMOTE_ADDR' => '198.18.0.1'])->assertRedirect($this->url('/2fa/enroll'));

        $secret = OwnerAccount::where('email', self::EMAIL)->firstOrFail()->two_factor_secret;
        $code = app(Google2FA::class)->getCurrentOtp($secret);

        $this->post($this->url('/2fa/enroll'), ['code' => $code])
            ->assertRedirect($this->url('/2fa/recovery-codes'));

        $this->post($this->url('/2fa/recovery-codes/dismiss'))->assertRedirect('/dashboard');
    }
}
