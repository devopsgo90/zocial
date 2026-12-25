<?php

namespace Tests\Feature\Admin;

use App\Models\AdminAuditLog;
use App\Models\OwnerAccount;
use App\Services\TwoFactorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * TASK-208: password change requires the current password; 2FA reset and
 * recovery-code regeneration require password confirmation within 10 minutes
 * (session window or a current_password field in the same request). Every
 * attempt is audited, and repeated failures lock per owner.
 */
class OwnerPasswordReauthTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'owner@example.com';

    private const PASSWORD = 'correct-horse-battery';

    private const NEW_PASSWORD = 'new-correct-horse-battery';

    private int $loginCount = 0;

    protected function setUp(): void
    {
        parent::setUp();

        // Sessions must persist across requests in the test process.
        config(['session.driver' => 'file']);

        // Limiter counters persist in cache across test methods — clear the
        // TASK-208 keys so a lockout test can't poison later ones.
        RateLimiter::clear('owner-reauth:1');
        RateLimiter::clear('owner-password-change:1');
        RateLimiter::clear('owner-2fa:1');
        RateLimiter::clear('owner-password:'.self::EMAIL);

        $this->artisan('zocial:owner:provision', [
            '--email' => self::EMAIL,
            '--name' => 'Portal Owner',
            '--password' => self::PASSWORD,
        ])->assertExitCode(0); // default: secret generated, unconfirmed -> enrollment forced
    }

    private function url(string $path): string
    {
        return 'http://'.config('admin.domain').$path;
    }

    private function otp(string $secret): string
    {
        return app(Google2FA::class)->getCurrentOtp($secret);
    }

    private function loginOwner(): TestResponse
    {
        $this->loginCount++;

        return $this->post($this->url('/login'), [
            'email' => self::EMAIL,
            'password' => self::PASSWORD,
        ], [], [], [], ['REMOTE_ADDR' => '203.0.113.'.min(250, $this->loginCount)]);
    }

    /**
     * Provisioned owner (unconfirmed secret) -> password login -> TOTP
     * enrollment -> fully authenticated session with recovery codes in the
     * session (owner_2fa_new_codes).
     */
    private function enrolledOwner(): OwnerAccount
    {
        $this->loginOwner()
            ->assertRedirect($this->url('/2fa/enroll'));

        $owner = OwnerAccount::query()->firstOrFail();

        $this->post($this->url('/2fa/enroll'), ['code' => $this->otp($owner->two_factor_secret)])
            ->assertRedirect($this->url('/2fa/recovery-codes'));

        return $owner->fresh();
    }

    private function recoveryCodes(): array
    {
        $codes = session('owner_2fa_new_codes');

        return is_array($codes) ? $codes : [];
    }

    private function assertAudited(string $action): void
    {
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => $action,
            'owner_id' => OwnerAccount::query()->firstOrFail()->id,
        ]);
    }

    private function lastAudit(string $action): AdminAuditLog
    {
        return AdminAuditLog::where('action', $action)->latest('id')->firstOrFail();
    }

    public function test_guest_cannot_reach_password_or_reauth_routes(): void
    {
        $this->get($this->url('/settings/password'))->assertRedirect($this->url('/login'));
        $this->post($this->url('/settings/password'), [
            'current_password' => self::PASSWORD,
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ])->assertRedirect($this->url('/login'));
        $this->get($this->url('/password/reauth'))->assertRedirect($this->url('/login'));
        $this->post($this->url('/2fa/reset'), ['current_password' => self::PASSWORD])
            ->assertRedirect($this->url('/login'));
    }

    public function test_password_change_requires_current_password(): void
    {
        $owner = $this->enrolledOwner();

        $response = $this->post($this->url('/settings/password'), [
            'current_password' => 'wrong-password',
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ]);

        $response->assertSessionHasErrors('current_password');
        $this->assertTrue(Hash::check(self::PASSWORD, $owner->fresh()->password));
        $this->assertFalse(Hash::check(self::NEW_PASSWORD, $owner->fresh()->password));
        $this->assertAuthenticatedAs($owner, 'owner');
        $this->assertAudited('owner.password.changed.failed');
    }

    public function test_password_change_updates_password_and_sets_reauth_window(): void
    {
        $owner = $this->enrolledOwner();

        $response = $this->post($this->url('/settings/password'), [
            'current_password' => self::PASSWORD,
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ]);

        $response->assertRedirect($this->url('/settings/password'));
        $response->assertSessionHas('success');
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $owner->fresh()->password));
        $this->assertAuthenticatedAs($owner, 'owner');
        $this->assertNotNull(session('owner_password_confirmed_at'));
        $this->assertAudited('owner.password.changed');
    }

    public function test_password_change_requires_matching_confirmation(): void
    {
        $owner = $this->enrolledOwner();

        $this->post($this->url('/settings/password'), [
            'current_password' => self::PASSWORD,
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => 'mismatch',
        ])->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check(self::PASSWORD, $owner->fresh()->password));
        $this->assertDatabaseMissing('admin_audit_logs', ['action' => 'owner.password.changed']);
    }

    public function test_password_change_rejects_weak_password(): void
    {
        $owner = $this->enrolledOwner();

        $this->post($this->url('/settings/password'), [
            'current_password' => self::PASSWORD,
            'password' => 'short1',
            'password_confirmation' => 'short1',
        ])->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check(self::PASSWORD, $owner->fresh()->password));
    }

    public function test_password_change_locks_after_repeated_failures(): void
    {
        $owner = $this->enrolledOwner();

        for ($i = 0; $i < 10; $i++) {
            $this->post($this->url('/settings/password'), [
                'current_password' => 'wrong-password',
                'password' => self::NEW_PASSWORD,
                'password_confirmation' => self::NEW_PASSWORD,
            ])->assertSessionHasErrors('current_password');
        }

        // 11th attempt: locked before the credentials are checked.
        $this->post($this->url('/settings/password'), [
            'current_password' => self::PASSWORD,
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ])->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check(self::PASSWORD, $owner->fresh()->password));
        $this->assertAudited('owner.password.changed.locked');
    }

    public function test_regenerate_requires_password_when_no_fresh_reauth(): void
    {
        $owner = $this->enrolledOwner();
        $oldCodes = $this->recoveryCodes();

        $this->post($this->url('/2fa/recovery-codes/regenerate'), ['code' => $this->otp($owner->two_factor_secret)])
            ->assertSessionHasErrors('current_password');

        $this->assertTrue(app(TwoFactorService::class)->verifyRecoveryCode($owner->fresh(), $oldCodes[0]));
        $this->assertAudited('owner.password.reauth.failed');
        $this->assertSame('missing', $this->lastAudit('owner.password.reauth.failed')->metadata['reason']);
    }

    public function test_regenerate_rejects_wrong_password(): void
    {
        $owner = $this->enrolledOwner();
        $oldCodes = $this->recoveryCodes();

        $this->post($this->url('/2fa/recovery-codes/regenerate'), [
            'code' => $this->otp($owner->two_factor_secret),
            'current_password' => 'wrong-password',
        ])->assertSessionHasErrors('current_password');

        $this->assertTrue(app(TwoFactorService::class)->verifyRecoveryCode($owner->fresh(), $oldCodes[0]));
        $this->assertSame('incorrect', $this->lastAudit('owner.password.reauth.failed')->metadata['reason']);
    }

    public function test_regenerate_succeeds_with_current_password(): void
    {
        $owner = $this->enrolledOwner();
        $oldCodes = $this->recoveryCodes();
        $oldSecret = $owner->two_factor_secret;

        $this->post($this->url('/2fa/recovery-codes/regenerate'), [
            'code' => $this->otp($oldSecret),
            'current_password' => self::PASSWORD,
        ])->assertRedirect($this->url('/2fa/recovery-codes'));

        $owner = $owner->fresh();
        $this->assertFalse(app(TwoFactorService::class)->verifyRecoveryCode($owner, $oldCodes[0]));

        $newCodes = session('owner_2fa_new_codes');
        $this->assertNotEmpty($newCodes);
        $this->assertTrue(app(TwoFactorService::class)->verifyRecoveryCode($owner, $newCodes[0]));

        $this->assertAudited('owner.password.reauth'); // source=request, in-request confirmation
        $this->assertAudited('owner.2fa_recovery_codes_regenerated');
        $this->assertSame('request', $this->lastAudit('owner.password.reauth')->metadata['source']);
    }

    public function test_regenerate_succeeds_with_fresh_reauth_window_without_password(): void
    {
        $owner = $this->enrolledOwner();
        $oldCodes = $this->recoveryCodes();

        $this->withSession(['owner_password_confirmed_at' => now()])
            ->post($this->url('/2fa/recovery-codes/regenerate'), ['code' => $this->otp($owner->two_factor_secret)])
            ->assertRedirect($this->url('/2fa/recovery-codes'));

        $this->assertFalse(app(TwoFactorService::class)->verifyRecoveryCode($owner->fresh(), $oldCodes[0]));
        $this->assertNotEmpty(session('owner_2fa_new_codes'));
    }

    public function test_regenerate_rejects_expired_reauth_window(): void
    {
        $owner = $this->enrolledOwner();
        $oldCodes = $this->recoveryCodes();

        $this->withSession(['owner_password_confirmed_at' => now()->subMinutes(11)])
            ->post($this->url('/2fa/recovery-codes/regenerate'), ['code' => $this->otp($owner->two_factor_secret)])
            ->assertSessionHasErrors('current_password');

        $this->assertTrue(app(TwoFactorService::class)->verifyRecoveryCode($owner->fresh(), $oldCodes[0]));
    }

    public function test_reset_requires_password_when_stale(): void
    {
        $owner = $this->enrolledOwner();

        $this->post($this->url('/2fa/reset'))->assertSessionHasErrors('current_password');

        $this->assertAuthenticatedAs($owner, 'owner');
        $this->assertNotNull($owner->fresh()->two_factor_confirmed_at);
        $this->assertAudited('owner.password.reauth.failed');
    }

    public function test_reset_succeeds_with_current_password_and_forces_re_enrollment(): void
    {
        $owner = $this->enrolledOwner();
        $oldSecret = $owner->two_factor_secret;

        $response = $this->post($this->url('/2fa/reset'), ['current_password' => self::PASSWORD]);

        $response->assertRedirect($this->url('/login'));
        $response->assertSessionHas('success');
        $this->assertGuest('owner');

        $reset = $owner->fresh();
        $this->assertNotNull($reset->two_factor_secret);
        $this->assertNotSame($oldSecret, $reset->two_factor_secret);
        $this->assertNull($reset->two_factor_confirmed_at);
        $this->assertAudited('owner.2fa.reset');

        // New unconfirmed secret -> next password login forces enrollment.
        $this->loginOwner()->assertRedirect($this->url('/2fa/enroll'));
    }

    public function test_reset_succeeds_with_fresh_reauth_window_without_password(): void
    {
        $owner = $this->enrolledOwner();

        $this->withSession(['owner_password_confirmed_at' => now()])
            ->post($this->url('/2fa/reset'))
            ->assertRedirect($this->url('/login'));

        $this->assertGuest('owner');
        $this->assertNull($owner->fresh()->two_factor_confirmed_at);
        $this->assertAudited('owner.2fa.reset');
    }

    public function test_settings_and_reauth_pages_resolve_as_inertia(): void
    {
        $this->enrolledOwner();

        $this->get($this->url('/settings/password'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Settings/Password')
                ->where('title', 'Password')
                ->has('csrfToken'))
            ->assertSee('admin-console', false);

        $this->get($this->url('/password/reauth'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Settings/Reauth')
                ->where('title', 'Confirm password')
                ->has('csrfToken'))
            ->assertSee('admin-console', false);
    }

    public function test_reauth_page_opens_window_and_locks_after_repeated_failures(): void
    {
        $owner = $this->enrolledOwner();

        $response = $this->post($this->url('/password/reauth'), ['current_password' => self::PASSWORD]);
        $response->assertRedirect('/dashboard');
        $response->assertSessionHas('success');
        $this->assertNotNull(session('owner_password_confirmed_at'));
        $this->assertAudited('owner.password.reauth');
        $this->assertSame('page', $this->lastAudit('owner.password.reauth')->metadata['source']);

        // Window is open: regeneration needs no password field anymore.
        $this->post($this->url('/2fa/recovery-codes/regenerate'), ['code' => $this->otp($owner->two_factor_secret)])
            ->assertRedirect($this->url('/2fa/recovery-codes'));

        // Misuse path: 5 wrong passwords, then locked.
        for ($i = 0; $i < 5; $i++) {
            $this->post($this->url('/password/reauth'), ['current_password' => 'wrong-password'])
                ->assertSessionHasErrors('current_password');
        }

        $this->post($this->url('/password/reauth'), ['current_password' => 'wrong-password'])
            ->assertSessionHasErrors('current_password');

        $this->assertAudited('owner.password.reauth.locked');
        $this->assertTrue(Hash::check(self::PASSWORD, $owner->fresh()->password));
    }
}
