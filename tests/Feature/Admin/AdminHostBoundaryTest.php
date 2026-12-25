<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * TASK-201 (ADM-06, ADM-08): the admin host serves ONLY admin.* routes,
 * admin.* routes are unreachable elsewhere, and the owner session runs on
 * its own cookie with SameSite=Strict.
 */
class AdminHostBoundaryTest extends TestCase
{
    use RefreshDatabase;

    private string $adminHost;

    protected function setUp(): void
    {
        parent::setUp();

        config(['session.driver' => 'file']);

        $this->adminHost = (string) config('admin.domain');

        // Provisioned without 2FA so the host-boundary tests can exercise the
        // stack without TOTP steps; session enforcement is covered in
        // OwnerAuthorizationTest (TASK-205).
        $this->artisan('zocial:owner:provision', [
            '--email' => 'owner@example.com',
            '--name' => 'Portal Owner',
            '--password' => 'correct-horse-battery',
            '--without-2fa' => true,
        ])->assertExitCode(0);
    }

    private function loginOwner(): void
    {
        $this->post('http://'.$this->adminHost.'/login', [
            'email' => 'owner@example.com',
            'password' => 'correct-horse-battery',
        ], [], [], [], ['REMOTE_ADDR' => '127.0.0.1'])
            ->assertRedirect('http://'.$this->adminHost.'/dashboard');
    }

    /** Absolute URL with the admin host — Request::create ignores HTTP_HOST when the URL carries a host. */
    private function adminGet(string $uri): TestResponse
    {
        return $this->get('http://'.$this->adminHost.$uri);
    }

    /** Absolute URL on the primary host — after an admin-host call the app URL follows the last request, so always build absolute. */
    private function siteGet(string $uri): TestResponse
    {
        return $this->get('http://127.0.0.1:8100'.$uri);
    }

    public function test_user_site_still_works_on_the_primary_host(): void
    {
        $this->siteGet('/auth/login')->assertOk();
    }

    public function test_admin_routes_are_not_reachable_on_other_hosts(): void
    {
        $this->siteGet('/ping')->assertNotFound();
        $this->siteGet('/__me')->assertNotFound();
    }

    public function test_admin_ping_answers_on_the_admin_host(): void
    {
        $this->loginOwner();

        $this->adminGet('/ping')
            ->assertOk()
            ->assertJson(['pong' => true, 'guard' => true]);
    }

    public function test_user_site_routes_return_404_on_the_admin_host(): void
    {
        // 404 even where the user route would normally redirect (feed) —
        // the boundary check runs before handlers.
        $this->adminGet('/auth/login')->assertNotFound();
        $this->adminGet('/feed')->assertNotFound();
        $this->adminGet('/u/anyone')->assertNotFound();
    }

    public function test_a_social_user_session_does_not_reach_owner_routes(): void
    {
        $user = User::factory()->create();

        // Same-host cookie sharing is impossible in production (separate
        // hosts); here we simulate the worst case: a web-guard session
        // active while requesting an owner route on the admin host.
        $this->actingAs($user)
            ->adminGet('/__me')
            ->assertRedirect(route('admin.login'));
    }

    public function test_unauthenticated_owner_routes_redirect_to_owner_login_not_user_login(): void
    {
        $this->adminGet('/__me')
            ->assertRedirect(route('admin.login'));
    }

    public function test_owner_routes_use_a_dedicated_strict_session_cookie(): void
    {
        // StartSession only emits the cookie for real storage drivers; the
        // suite's array driver would skip it. File keeps the test hermetic.
        config(['session.driver' => 'file']);

        $this->loginOwner();

        $adminResponse = $this->adminGet('/ping');
        $setCookie = implode("\n", $adminResponse->headers->getCookies()
            ? array_map(fn ($c) => (string) $c, $adminResponse->headers->getCookies())
            : [$adminResponse->headers->get('Set-Cookie') ?? '']);

        $this->assertStringContainsString('zocial_owner_session', $setCookie);
        $this->assertStringContainsString('samesite=strict', strtolower($setCookie));
        $this->assertStringNotContainsString('zocial_session=', $setCookie);
    }

    public function test_user_site_session_cookie_is_untouched(): void
    {
        // Fresh app in a separate test: the ConfigureOwnerSession middleware
        // mutates shared config in-process, so admin and user scenarios must
        // not share a test (under FPM every request boots a fresh app).
        $response = $this->siteGet('/auth/login');
        $cookie = implode("\n", array_map(fn ($c) => (string) $c, $response->headers->getCookies() ?? []));

        // Default user-session cookie (Str::slug(APP_NAME)."-session").
        $this->assertStringContainsString('zocial-', $cookie);
        $this->assertStringNotContainsString('zocial_owner_session', $cookie);
    }
}
