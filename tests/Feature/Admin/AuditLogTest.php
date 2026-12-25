<?php

namespace Tests\Feature\Admin;

use App\Models\AdminAuditLog;
use App\Models\OwnerAccount;
use App\Services\AuditLogger;
use App\Services\TwoFactorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * TASK-206: AuditLogger (ADM-11) — every authentication event is recorded
 * with ip + user agent inside the caller's transaction, and audit rows have
 * no update/delete path (append-only by convention and by the app surface).
 *
 * Note: this build's MakesHttpRequests::post() only accepts ($uri, $data,
 * $headers) — extra args are dropped — so IP/UA go through $this->call()
 * with a $server array.
 */
class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'owner@example.com';

    private const PASSWORD = 'correct-horse-battery';

    private int $loginCount = 0;

    private int $ipBase = 0;

    protected function setUp(): void
    {
        parent::setUp();

        // Unique IP per test method: the login throttle keys include the IP
        // and counters live in a persistent cache across test methods, so
        // reused IPs would get throttled mid-run.
        static $testSeq = 0;
        $this->ipBase = 100 + (++$testSeq % 200);
    }

    private function url(string $path): string
    {
        return 'http://'.config('admin.domain').$path;
    }

    private function provision(array $options = []): void
    {
        $this->artisan('zocial:owner:provision', array_merge([
            '--email' => self::EMAIL,
            '--name' => 'Portal Owner',
            '--password' => self::PASSWORD,
        ], $options))->assertExitCode(0);
    }

    private function otp(?string $secret = null): string
    {
        $secret ??= OwnerAccount::owner()->two_factor_secret;

        return app(Google2FA::class)->getCurrentOtp($secret);
    }

    private function wrongOtp(): string
    {
        return app(Google2FA::class)->getCurrentOtp(app(TwoFactorService::class)->generateSecret());
    }

    private function postAs(string $path, array $data, string $ip): TestResponse
    {
        return $this->call('POST', $this->url($path), $data, [], [], ['REMOTE_ADDR' => $ip]);
    }

    private function loginPost(array $data, ?string $ip = null, ?string $ua = null): TestResponse
    {
        $this->loginCount++;

        return $this->call('POST', $this->url('/login'), $data, [], [], [
            'REMOTE_ADDR' => $ip ?? '203.0.113.'.min(250, $this->ipBase + $this->loginCount),
            'HTTP_USER_AGENT' => $ua ?? 'AuditTest/1.0',
        ]);
    }

    private function latestLoginRow(): AdminAuditLog
    {
        return AdminAuditLog::where('action', 'owner.login')->latest('id')->firstOrFail();
    }

    public function test_login_success_is_audited_with_ip_and_user_agent(): void
    {
        $this->provision(['--without-2fa' => true]);

        $response = $this->loginPost(
            ['email' => self::EMAIL, 'password' => self::PASSWORD],
            '203.0.113.77',
            'AuditTest/1.0',
        );
        $this->assertStringContainsString('/dashboard', $response->headers->get('Location'));

        $row = AdminAuditLog::where('action', 'owner.login')->sole();
        $this->assertSame(OwnerAccount::owner()->id, $row->owner_id);
        $this->assertSame('owner', $row->target_type);
        $this->assertNull($row->target_id);
        $this->assertSame('password', $row->metadata['method']);
        $this->assertSame('203.0.113.77', $row->ip);
        $this->assertSame('AuditTest/1.0', $row->user_agent);
        $this->assertNotNull($row->created_at);
    }

    public function test_login_failure_is_audited_without_owner_and_truncates_ua(): void
    {
        $this->provision(['--without-2fa' => true]);

        $longUa = str_repeat('x', 300);
        $response = $this->loginPost(
            ['email' => 'Owner@Example.com', 'password' => 'wrong-password'],
            '203.0.113.78',
            $longUa,
        );
        $response->assertSessionHasErrors('credentials');

        $row = AdminAuditLog::where('action', 'owner.login.failed')->sole();
        $this->assertNull($row->owner_id, 'failed login has no authenticated owner to attribute');
        $this->assertSame('owner@example.com', $row->metadata['email'], 'email normalized lowercase');
        $this->assertSame('203.0.113.78', $row->ip);
        $this->assertSame(255, strlen($row->user_agent), 'user agent capped at the column limit');
    }

    public function test_logout_is_audited(): void
    {
        $this->provision(['--without-2fa' => true]);
        $this->loginPost(['email' => self::EMAIL, 'password' => self::PASSWORD]);

        $this->postAs('/logout', [], '203.0.113.79')->assertRedirect();

        $row = AdminAuditLog::where('action', 'owner.logout')->sole();
        $this->assertSame(OwnerAccount::owner()->id, $row->owner_id);
        $this->assertSame('203.0.113.79', $row->ip);
    }

    public function test_2fa_enrollment_flow_is_audited(): void
    {
        $this->provision(); // secret generated, unconfirmed → forced enrollment

        $this->loginPost(['email' => self::EMAIL, 'password' => self::PASSWORD])
            ->assertRedirect($this->url('/2fa/enroll'));

        $pending = AdminAuditLog::where('action', 'owner.password_verified_pending_2fa')->sole();
        $this->assertSame('enroll', $pending->metadata['next']);

        // Invalid enrollment code rejected + logged.
        $this->postAs('/2fa/enroll', ['code' => $this->wrongOtp()], '203.0.113.80')
            ->assertRedirect($this->url('/2fa/enroll'))
            ->assertSessionHasErrors('code');
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'owner.2fa_enroll.failed']);

        // Valid enrollment: enrolled event + login with method=enroll.
        $this->postAs('/2fa/enroll', ['code' => $this->otp()], '203.0.113.81')
            ->assertRedirect($this->url('/2fa/recovery-codes'));
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'owner.2fa_enrolled']);
        $this->assertSame('enroll', $this->latestLoginRow()->metadata['method']);

        // Regenerate with invalid TOTP is logged (was missing before TASK-206).
        // TASK-208: regeneration also requires password confirmation.
        $this->postAs('/2fa/recovery-codes/regenerate', ['code' => $this->wrongOtp(), 'current_password' => self::PASSWORD], '203.0.113.82')
            ->assertSessionHasErrors('code');
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'owner.2fa_regenerate.failed']);

        // Regenerate with valid TOTP logged.
        $this->postAs('/2fa/recovery-codes/regenerate', ['code' => $this->otp(), 'current_password' => self::PASSWORD], '203.0.113.83')
            ->assertRedirect($this->url('/2fa/recovery-codes'));
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'owner.2fa_recovery_codes_regenerated']);
    }

    public function test_2fa_challenge_flow_is_audited_including_single_use_reuse(): void
    {
        $this->provision();

        $this->loginPost(['email' => self::EMAIL, 'password' => self::PASSWORD]);
        $this->postAs('/2fa/enroll', ['code' => $this->otp()], '203.0.113.84')
            ->assertRedirect($this->url('/2fa/recovery-codes'));

        $response = $this->get($this->url('/2fa/recovery-codes'));
        $response->assertOk();
        preg_match_all('/<code>([a-z0-9-]{14})<\/code>/', $response->getContent(), $m);
        $codes = $m[1] ?? [];
        $this->assertCount(8, $codes);

        // Log out, then log in again so the next request lands on the
        // challenge step (the session from enroll is fully authenticated).
        $this->postAs('/logout', [], '203.0.113.85');
        $this->loginPost(['email' => self::EMAIL, 'password' => self::PASSWORD]);

        // Invalid challenge → failed + counted (lockout counter).
        $this->postAs('/2fa/challenge', ['code' => $this->wrongOtp()], '203.0.113.86')
            ->assertRedirect($this->url('/2fa/challenge'));
        $failed = AdminAuditLog::where('action', 'owner.login.failed')->latest('id')->firstOrFail();
        $this->assertSame('two_factor', $failed->metadata['reason']);
        $this->assertSame('203.0.113.86', $failed->ip);

        // Valid TOTP challenge → owner.login method=totp.
        $this->postAs('/2fa/challenge', ['code' => $this->otp()], '203.0.113.87')
            ->assertRedirect($this->url('/dashboard'));
        $this->assertSame('totp', $this->latestLoginRow()->metadata['method']);
        $this->assertSame('203.0.113.87', $this->latestLoginRow()->ip);

        // Recovery code challenge → method=recovery.
        $this->postAs('/logout', [], '203.0.113.87');
        $this->loginPost(['email' => self::EMAIL, 'password' => self::PASSWORD]);
        $this->postAs('/2fa/challenge', ['code' => $codes[0]], '203.0.113.88')
            ->assertRedirect($this->url('/dashboard'));
        $this->assertSame('recovery', $this->latestLoginRow()->metadata['method']);

        // Reusing the consumed recovery code is a logged failure.
        $this->postAs('/logout', [], '203.0.113.88');
        $this->loginPost(['email' => self::EMAIL, 'password' => self::PASSWORD]);
        $this->postAs('/2fa/challenge', ['code' => $codes[0]], '203.0.113.89')
            ->assertRedirect($this->url('/2fa/challenge'));
        $this->assertSame('two_factor', AdminAuditLog::where('action', 'owner.login.failed')->latest('id')->firstOrFail()->metadata['reason']);
    }

    public function test_enroll_resume_auto_login_is_audited(): void
    {
        $this->provision(); // unconfirmed secret
        $this->loginPost(['email' => self::EMAIL, 'password' => self::PASSWORD])
            ->assertRedirect($this->url('/2fa/enroll'));

        // Account confirmed out-of-band while a pending session exists.
        OwnerAccount::owner()->forceFill(['two_factor_confirmed_at' => now()])->save();

        // POST /2fa/enroll with confirmed account → auto-login (was unaudited).
        $this->postAs('/2fa/enroll', [], '203.0.113.95')->assertRedirect($this->url('/dashboard'));
        $this->assertAuthenticatedAs(OwnerAccount::owner(), 'owner');
        $this->assertSame('enroll_resume', $this->latestLoginRow()->metadata['method']);
        $this->assertSame('203.0.113.95', $this->latestLoginRow()->ip);

        // GET /2fa/enroll (showEnrollment) has the same auto-login path.
        $this->postAs('/logout', [], '203.0.113.95');
        $this->loginPost(['email' => self::EMAIL, 'password' => self::PASSWORD]);
        $this->get($this->url('/2fa/enroll'))->assertRedirect($this->url('/dashboard'));
        $this->assertSame('enroll_resume', $this->latestLoginRow()->metadata['method']);
    }

    public function test_audit_write_is_atomic_inside_caller_transaction(): void
    {
        $this->provision(['--without-2fa' => true]);
        $this->loginPost(['email' => self::EMAIL, 'password' => self::PASSWORD]);
        $owner = OwnerAccount::owner();
        $loginIp = '203.0.113.'.min(250, $this->ipBase + $this->loginCount);

        // Rolled back: the row must not survive the exception.
        try {
            DB::transaction(function () use ($owner) {
                AuditLogger::record('test.atomic.rollback', $owner);

                throw new \RuntimeException('rollback test');
            });
        } catch (\RuntimeException) {
            // expected
        }
        $this->assertDatabaseMissing('admin_audit_logs', ['action' => 'test.atomic.rollback']);

        // Committed: the row persists with request ip/user agent.
        AuditLogger::record('test.atomic.commit', $owner, 'owner', null, ['note' => 'committed']);
        $row = AdminAuditLog::where('action', 'test.atomic.commit')->sole();
        $this->assertSame($loginIp, $row->ip);
        $this->assertSame('AuditTest/1.0', $row->user_agent);
    }

    public function test_audit_rows_have_no_mutating_path(): void
    {
        // No admin.* route accepts PUT/PATCH/DELETE — the log is read-only
        // surface (the TASK-207 viewer stays GET-only).
        foreach (Route::getRoutes() as $route) {
            $name = $route->getName() ?? '';
            if (! str_starts_with($name, 'admin.')) {
                continue;
            }
            foreach (['PUT', 'PATCH', 'DELETE'] as $verb) {
                $this->assertNotContains($verb, $route->methods(), "Route {$name} accepts {$verb} — audit rows must be append-only.");
            }
        }

        // AuditLogger exposes only record(); AdminAuditLog declares no
        // mutators (its Laravel 11 casts() helper is not one); no updated_at.
        $loggerMethods = collect((new \ReflectionClass(AuditLogger::class))->getMethods())
            ->filter(fn ($m) => $m->getDeclaringClass()->getName() === AuditLogger::class)
            ->map(fn ($m) => $m->getName())
            ->all();
        $this->assertSame(['record'], $loggerMethods);

        $mutators = ['update', 'delete', 'destroy', 'forceDelete', 'save', 'fill', 'forceFill', 'upsert', 'insert'];
        $declared = collect((new \ReflectionClass(AdminAuditLog::class))->getMethods())
            ->filter(fn ($m) => $m->getDeclaringClass()->getName() === AdminAuditLog::class)
            ->map(fn ($m) => $m->getName())
            ->all();
        foreach ($declared as $method) {
            $this->assertNotContains($method, $mutators, "AdminAuditLog declares {$method} — audit rows must not be mutable through the model.");
        }

        $this->assertNull((new AdminAuditLog)->getUpdatedAtColumn());
        $this->assertFalse(Schema::hasColumn('admin_audit_logs', 'updated_at'));
    }
}
