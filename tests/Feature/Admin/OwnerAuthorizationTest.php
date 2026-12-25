<?php

namespace Tests\Feature\Admin;

use App\Http\Middleware\EnsureOwner;
use App\Http\Middleware\EnsureOwnerIpAllowlist;
use App\Models\OwnerAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * TASK-205: the owner session stack — host boundary (web), optional IP
 * allowlist (ADM-12), auth:owner, and EnsureOwner (ADM-08: 30 min idle,
 * 12 h absolute, 2FA-verified fail-closed). Also the owner gates, which
 * share EnsureOwner::sessionValid() so HTTP and Gate can't drift.
 *
 * Timers are driven with time travel (real middleware, real session files);
 * marker tampering uses synthetic requests because withSession() starts a
 * blank session that drops the authenticated state.
 */
class OwnerAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'owner@example.com';

    private const PASSWORD = 'correct-horse-battery';

    private const ALLOWED_IP = '203.0.113.60';

    protected function setUp(): void
    {
        parent::setUp();

        config(['session.driver' => 'file']);

        $this->artisan('zocial:owner:provision', [
            '--email' => self::EMAIL,
            '--name' => 'Portal Owner',
            '--password' => self::PASSWORD,
        ])->assertExitCode(0);
    }

    private function url(string $path): string
    {
        return 'http://'.config('admin.domain').$path;
    }

    private function getFromIp(string $ip, string $path): TestResponse
    {
        return $this->call('GET', $this->url($path), [], [], [], ['REMOTE_ADDR' => $ip]);
    }

    private function otp(?string $secret = null): string
    {
        $secret ??= OwnerAccount::owner()->two_factor_secret;

        return app(Google2FA::class)->getCurrentOtp($secret);
    }

    private function loginWith2fa(string $ip = self::ALLOWED_IP): void
    {
        $this->post($this->url('/login'), [
            'email' => self::EMAIL,
            'password' => self::PASSWORD,
        ], [], [], [], ['REMOTE_ADDR' => $ip])->assertRedirect($this->url('/2fa/enroll'));

        $this->post($this->url('/2fa/enroll'), ['code' => $this->otp()], [], [], [], ['REMOTE_ADDR' => $ip])
            ->assertRedirect($this->url('/2fa/recovery-codes'));

        $this->post($this->url('/2fa/recovery-codes/dismiss'), [], [], [], ['REMOTE_ADDR' => $ip])
            ->assertRedirect($this->url('/dashboard'));

        $this->assertAuthenticatedAs(OwnerAccount::owner(), 'owner');
    }

    public function test_every_admin_route_has_the_required_stack(): void
    {
        // Pre-authentication entry pages only (login + 2FA enroll/challenge).
        $guestRoutes = [
            'admin.login',
            'admin.login.attempt',
            'admin.2fa.challenge',
            'admin.2fa.challenge.store',
            'admin.2fa.enroll',
            'admin.2fa.enroll.store',
        ];

        $authenticated = 0;

        foreach (Route::getRoutes() as $route) {
            if ($route->getDomain() !== (string) config('admin.domain')) {
                continue;
            }

            $name = $route->getName() ?? '(unnamed)';
            $middleware = $route->middleware();

            $this->assertContains(EnsureOwnerIpAllowlist::class, $middleware, "Route {$name} is missing the IP allowlist middleware.");
            $this->assertContains('web', $middleware, "Route {$name} is not behind the web group (host boundary + session).");

            if (in_array($name, $guestRoutes, true)) {
                $this->assertNotContains('auth:owner', $middleware, "Guest route {$name} must not require auth:owner.");
                $this->assertNotContains(EnsureOwner::class, $middleware, "Guest route {$name} must not require EnsureOwner.");

                continue;
            }

            $this->assertContains('auth:owner', $middleware, "Route {$name} is missing auth:owner.");
            $this->assertContains(EnsureOwner::class, $middleware, "Route {$name} is missing EnsureOwner (idle/absolute/2FA enforcement).");
            $authenticated++;
        }

        $this->assertGreaterThanOrEqual(7, $authenticated, 'route scan looked empty');
    }

    public function test_idle_timeout_destroys_the_session(): void
    {
        $this->loginWith2fa();

        $this->travelTo(now()->addMinutes(31));
        $this->get($this->url('/dashboard'))
            ->assertRedirect($this->url('/login'))
            ->assertSessionHasErrors('credentials');

        $this->assertGuest('owner');
        $this->travelBack();
    }

    public function test_absolute_lifetime_destroys_the_session(): void
    {
        $this->loginWith2fa();

        $this->travelTo(now()->addHours(13));
        $this->get($this->url('/dashboard'))->assertRedirect($this->url('/login'));

        $this->assertGuest('owner');
        $this->travelBack();
    }

    public function test_activity_refreshes_the_idle_window(): void
    {
        $this->loginWith2fa();
        $loginAt = now();

        // Minute 29: still valid, refreshes last activity to +29.
        $this->travelTo($loginAt->copy()->addMinutes(29));
        $this->get($this->url('/dashboard'))->assertOk();

        // Minute 58: valid only if the activity was refreshed at +29
        // (window would end at +30 without the refresh).
        $this->travelTo($loginAt->copy()->addMinutes(58));
        $this->get($this->url('/dashboard'))->assertOk();

        // Minute 89: expired from the refreshed activity at +58
        // (window ended +88; the +60 request would itself refresh).
        $this->travelTo($loginAt->copy()->addMinutes(89));
        $this->get($this->url('/dashboard'))->assertRedirect($this->url('/login'));

        $this->travelBack();
    }

    public function test_2fa_disabled_keeps_session_valid(): void
    {
        $this->loginWith2fa();

        // 2FA disabled server-side: no secret → flag check skipped → the
        // existing session stays valid.
        OwnerAccount::owner()->forceFill([
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        $this->get($this->url('/dashboard'))->assertOk();
        $this->assertAuthenticatedAs(OwnerAccount::owner(), 'owner');
    }

    public function test_gate_tracks_owner_session_validity(): void
    {
        // Guest on a clean app: denied.
        $this->assertFalse(Gate::allows('owner.access'));

        $this->loginWith2fa();
        $owner = OwnerAccount::owner();

        // Synthetic requests carry ISO-string markers (the app's json session
        // serialization round-trip) through the same closure the Gate uses.
        Auth::guard('owner')->setUser($owner);
        $this->app->instance('request', $this->syntheticOwnerRequest());
        $this->assertTrue(Gate::allows('owner.access'));
        $this->assertTrue(Gate::allows('owner.2fa.manage'));

        // Absolute lifetime expired.
        $this->app->instance('request', $this->syntheticOwnerRequest([
            'owner_login_at' => now()->subHours(13)->toIso8601String(),
        ]));
        $this->assertFalse(Gate::allows('owner.access'));

        // Idle expired.
        $this->app->instance('request', $this->syntheticOwnerRequest([
            'owner_last_activity' => now()->subMinutes(31)->toIso8601String(),
        ]));
        $this->assertFalse(Gate::allows('owner.access'));

        // Missing 2FA marker while a secret exists.
        $this->app->instance('request', $this->syntheticOwnerRequest([
            'owner_2fa_verified_at' => null,
        ]));
        $this->assertFalse(Gate::allows('owner.access'));

        // Unparseable marker: fail closed.
        $this->app->instance('request', $this->syntheticOwnerRequest([
            'owner_login_at' => 'not-a-date',
        ]));
        $this->assertFalse(Gate::allows('owner.access'));

        // Web-guard (social) user without an owner session: denied.
        Auth::guard('owner')->forgetUser();
        $this->actingAs(User::factory()->create());
        $this->app->instance('request', $this->syntheticOwnerRequest());
        $this->assertFalse(Gate::allows('owner.access'));
    }

    public function test_ip_allowlist_gates_the_whole_admin_host(): void
    {
        config(['admin.ip_allowlist' => [self::ALLOWED_IP]]);

        // Login pages covered too — no pre-auth bypass.
        $this->getFromIp('203.0.113.99', '/login')->assertNotFound();
        $this->getFromIp(self::ALLOWED_IP, '/login')->assertOk();

        // Loopback implicitly allowed (config/admin.php comment; local probes).
        $this->getFromIp('127.0.0.1', '/login')->assertOk();

        // Authenticated routes as well.
        $this->loginWith2fa();
        $this->getFromIp('203.0.113.99', '/dashboard')->assertNotFound();
        $this->getFromIp(self::ALLOWED_IP, '/dashboard')->assertOk();
    }

    /**
     * Synthetic request with an owner session holding the given markers as
     * ISO-8601 strings (json serialization round-trip).
     */
    private function syntheticOwnerRequest(array $overrides = []): Request
    {
        $session = $this->app['session']->driver();
        $session->setId('synthetic-'.Str::random(40));
        $session->start();
        $session->put(array_merge([
            'owner_login_at' => now()->toIso8601String(),
            'owner_last_activity' => now()->toIso8601String(),
            'owner_2fa_verified_at' => now()->toIso8601String(),
        ], $overrides));

        $request = Request::create('/dashboard', 'GET');
        $request->setLaravelSession($session);

        return $request;
    }
}
