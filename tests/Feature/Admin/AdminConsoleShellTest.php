<?php

namespace Tests\Feature\Admin;

use App\Models\OwnerAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * TASK-207: the admin console runs on its own Inertia entry (admin.tsx) with
 * its own root view (admin.app) — guest login page + authenticated dashboard
 * shell. Shell markup (nav items, logout form, drawer) is asserted in
 * resources/js/tests/AdminConsole.test.tsx (Vitest), because the initial
 * Inertia HTML carries only the page JSON, not the rendered DOM.
 */
class AdminConsoleShellTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'owner@example.com';

    private const PASSWORD = 'correct-horse-battery';

    private function adminCall(string $method, string $path, array $data = []): TestResponse
    {
        return $this->call($method, 'http://'.config('admin.domain').$path, $data);
    }

    private function provisionWithout2fa(): void
    {
        $this->artisan('zocial:owner:provision', [
            '--email' => self::EMAIL,
            '--name' => 'Portal Owner',
            '--password' => self::PASSWORD,
            '--without-2fa' => true,
        ])->assertExitCode(0);
    }

    public function test_guest_login_renders_inertia_page_with_admin_root_view(): void
    {
        $this->adminCall('GET', '/login')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Login')
                ->where('title', 'Sign in')
                ->has('csrfToken'))
            ->assertSee('admin-console', false);
    }

    public function test_authenticated_dashboard_renders_console_shell_page(): void
    {
        $this->provisionWithout2fa();

        $this->adminCall('POST', '/login', ['email' => self::EMAIL, 'password' => self::PASSWORD])
            ->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs(OwnerAccount::owner(), 'owner');

        $this->get('http://'.config('admin.domain').'/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Overview')
                ->where('title', 'Dashboard')
                ->where('auth.user.name', 'Portal Owner')
                ->where('auth.is_owner', true))
            ->assertSee('admin-console', false);
    }

    public function test_monitoring_route_renders_chart_page(): void
    {
        $this->provisionWithout2fa();

        $this->adminCall('POST', '/login', ['email' => self::EMAIL, 'password' => self::PASSWORD])
            ->assertRedirect('/dashboard');

        $this->get('http://'.config('admin.domain').'/monitoring')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Monitoring')
                ->where('title', 'Monitoring')
                ->has('poll.online'));
    }

    public function test_user_site_root_does_not_use_admin_root(): void
    {
        $this->get('/')->assertOk()->assertDontSee('id="admin"', false);
    }
}
