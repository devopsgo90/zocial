<?php

namespace Tests\Feature\Admin;

use App\Models\OwnerAccount;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * TASK-203: owner login/logout (ADM-04/07/08/11) plus the rate limit.
 */
class OwnerLoginTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'owner@example.com';

    private const PASSWORD = 'correct-horse-battery';

    protected function setUp(): void
    {
        parent::setUp();
        // Sessions must persist across requests in the test process (array driver does not).
        config(['session.driver' => 'file']);
        $this->provision();
    }

    private function provision(): void
    {
        $this->artisan('zocial:owner:provision', [
            '--email' => self::EMAIL,
            '--name' => 'Portal Owner',
            '--password' => self::PASSWORD,
            // login/logout throttle tests exercise the password-only path;
            // 2FA flows are covered by OwnerTwoFactorTest.
            '--without-2fa' => true,
        ])->assertExitCode(0);
    }

    private function adminPost(string $uri, array $data = [], ?string $ip = null)
    {
        $server = $ip ? ['REMOTE_ADDR' => $ip] : [];

        return $this->post('http://'.config('admin.domain').$uri, $data, [], [], [], $server);
    }

    public function test_login_page_is_reachable_on_admin_host_only(): void
    {
        $this->get('http://'.config('admin.domain').'/login')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Admin/Login')->where('title', 'Sign in'));
        $this->post('http://127.0.0.1:8100/login', ['email' => self::EMAIL, 'password' => self::PASSWORD])
            ->assertNotFound();
    }

    public function test_valid_credentials_log_in_owner_and_audit_it(): void
    {
        $response = $this->adminPost('/login', ['email' => self::EMAIL, 'password' => self::PASSWORD]);

        $response->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs(OwnerAccount::owner(), 'owner');

        $owner = OwnerAccount::owner()->fresh();
        $this->assertNotNull($owner->last_login_at);
        $this->assertNotNull($owner->last_login_ip);

        $log = DB::table('admin_audit_logs')->where('action', 'owner.login')->first();
        $this->assertNotNull($log);
        $this->assertSame(1, (int) $log->owner_id);
        $this->assertNull($log->target_id);
    }

    public function test_wrong_password_is_generic_locked_down_and_audited(): void
    {
        $response = $this->adminPost('/login', ['email' => self::EMAIL, 'password' => 'wrong-password-xyz']);

        $response->assertRedirect();
        $response->assertSessionHasErrors('credentials');
        $this->assertGuest('owner');
        $this->assertSame(
            'These credentials do not match our records.',
            session('errors')->first('credentials')
        );

        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'owner.login.failed', 'owner_id' => null]);
    }

    public function test_throttles_sixth_attempt_within_a_minute(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->adminPost('/login', ['email' => self::EMAIL, 'password' => 'wrong-attempt-'.$i])
                ->assertSessionHasErrors('credentials');
        }

        $this->adminPost('/login', ['email' => self::EMAIL, 'password' => 'wrong-attempt-final'])
            ->assertStatus(429);
    }

    public function test_logout_invalidates_owner_session_and_audits(): void
    {
        $this->adminPost('/login', ['email' => self::EMAIL, 'password' => self::PASSWORD])
            ->assertRedirect('/dashboard');

        $this->get('http://'.config('admin.domain').'/dashboard')->assertOk();

        $this->post('http://'.config('admin.domain').'/logout')->assertRedirect('/login');

        $this->assertGuest('owner');
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'owner.logout']);
        $this->get('http://'.config('admin.domain').'/dashboard')->assertRedirect('/login');
    }

    public function test_login_requires_csrf_token(): void
    {
        // CSRF is skipped inside the test framework (runningUnitTests), so
        // assert the guarantee at the middleware/group level; the live 419
        // is covered by deploy/admin-security-probes.sh (phase A9).
        $route = collect(app('router')->getRoutes())
            ->first(fn ($r) => $r->getName() === 'admin.login.attempt');

        $this->assertSame(config('admin.domain'), $route->getDomain());
        $this->assertContains(
            PreventRequestForgery::class,
            app('router')->getMiddlewareGroups()['web']
        );
    }

    public function test_social_user_cannot_use_owner_login_endpoint(): void
    {
        // Social credentials are simply not in the owner provider.
        $response = $this->adminPost('/login', ['email' => 'nobody@example.org', 'password' => 'whatever-123456']);
        $response->assertSessionHasErrors('credentials');
        $this->assertGuest('owner');
    }

    public function test_password_lock_after_ten_failures_within_15_minutes(): void
    {
        // Bypass the 5/min per-IP throttle so the per-account lock (10/15min)
        // is what binds; unique IPs keep the per-IP limit irrelevant anyway.
        RateLimiter::for('admin-login', fn () => [
            Limit::perMinute(1000)->by('test-bypass'),
        ]);

        for ($i = 0; $i < 10; $i++) {
            $this->adminPost('/login', ['email' => self::EMAIL, 'password' => 'bad-'.$i], '198.51.100.'.($i + 1))
                ->assertSessionHasErrors('credentials');
        }

        $this->adminPost('/login', ['email' => self::EMAIL, 'password' => self::PASSWORD], '198.51.100.99')
            ->assertSessionHasErrors('credentials');
        $this->assertGuest('owner');

        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'owner.login.failed']);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'owner.login.locked']);
    }
}
