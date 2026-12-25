<?php

namespace Tests\Feature\Admin;

use App\Models\OwnerAccount;
use App\Services\TwoFactorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * TASK-204: TOTP two-factor with forced enrollment and single-use recovery
 * codes (ADM-04). The owner stays unauthenticated until the second factor
 * verifies; secrets are encrypted at rest, recovery codes hashed.
 */
class OwnerTwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'owner@example.com';

    private const PASSWORD = 'correct-horse-battery';

    private int $loginCount = 0;

    protected function setUp(): void
    {
        parent::setUp();

        // Sessions must persist across requests in the test process.
        config(['session.driver' => 'file']);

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

    private function wrongOtp(): string
    {
        return app(Google2FA::class)->getCurrentOtp(app(TwoFactorService::class)->generateSecret());
    }

    private function loginViaPassword(): TestResponse
    {
        $this->loginCount++;

        return $this->post($this->url('/login'), [
            'email' => self::EMAIL,
            'password' => self::PASSWORD,
        ], [], [], [], ['REMOTE_ADDR' => '203.0.113.'.min(250, $this->loginCount)]);
    }

    private function logout(): void
    {
        $this->post($this->url('/logout'));
    }

    /**
     * Password -> forced enrollment -> recovery codes shown once -> dismissed
     * (fully logged in).
     *
     * @return string[] plaintext recovery codes as displayed
     */
    private function enrolledSession(): array
    {
        $this->loginViaPassword();
        $this->get($this->url('/2fa/enroll'))->assertOk();

        $owner = OwnerAccount::owner();
        $this->post($this->url('/2fa/enroll'), ['code' => $this->otp($owner->two_factor_secret)])
            ->assertRedirect($this->url('/2fa/recovery-codes'));

        $response = $this->get($this->url('/2fa/recovery-codes'));
        $response->assertOk();

        preg_match_all('/<code>([a-z0-9-]{14})<\/code>/', $response->getContent(), $m);
        $codes = $m[1] ?? [];
        $this->assertCount(8, $codes, 'enrollment must display 8 recovery codes');

        $this->post($this->url('/2fa/recovery-codes/dismiss'))->assertRedirect($this->url('/dashboard'));
        $this->assertAuthenticatedAs(OwnerAccount::owner(), 'owner');

        return $codes;
    }

    public function test_first_login_with_unconfirmed_secret_forces_enrollment(): void
    {
        $this->assertTrue(OwnerAccount::owner()->two_factor_secret !== null);
        $this->assertNull(OwnerAccount::owner()->two_factor_confirmed_at);

        $this->loginViaPassword()
            ->assertRedirect($this->url('/2fa/enroll'));

        $this->assertGuest('owner');

        // Not authenticated: dashboard is unreachable, challenge pages work
        // only with the pending session.
        $this->get($this->url('/dashboard'))->assertRedirect($this->url('/login'));
        $this->get($this->url('/2fa/enroll'))->assertOk();
    }

    public function test_enrollment_confirms_secret_and_stores_hashed_recovery_codes(): void
    {
        $codes = $this->enrolledSession();

        $owner = OwnerAccount::owner()->fresh();
        $this->assertTrue($owner->hasTwoFactor());
        $this->assertNotNull($owner->two_factor_confirmed_at);

        $stored = $owner->two_factor_recovery_codes;
        $this->assertIsArray($stored);
        $this->assertCount(8, $stored);

        foreach ($codes as $plain) {
            $this->assertNotContains($plain, $stored, 'recovery codes must be stored hashed');
            $this->assertTrue(collect($stored)->contains(fn (string $hash) => Hash::check($plain, $hash)));
        }

        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'owner.2fa_enrolled',
            'owner_id' => 1,
        ]);
    }

    public function test_enrollment_with_invalid_code_keeps_owner_pending(): void
    {
        $this->loginViaPassword();
        $this->get($this->url('/2fa/enroll'))->assertOk();

        $this->post($this->url('/2fa/enroll'), ['code' => $this->wrongOtp()])
            ->assertSessionHasErrors('code');

        $this->assertGuest('owner');
        $this->assertNull(OwnerAccount::owner()->two_factor_confirmed_at);
        $this->assertNull(OwnerAccount::owner()->two_factor_recovery_codes);
    }

    public function test_challenge_with_valid_totp_establishes_session(): void
    {
        $this->enrolledSession();
        $this->logout();

        $this->loginViaPassword()->assertRedirect($this->url('/2fa/challenge'));

        $this->get($this->url('/2fa/challenge'))->assertOk();

        $this->post($this->url('/2fa/challenge'), [
            'code' => $this->otp(OwnerAccount::owner()->two_factor_secret),
        ])->assertRedirect($this->url('/dashboard'));

        $this->assertAuthenticatedAs(OwnerAccount::owner(), 'owner');
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'owner.login', 'owner_id' => 1]);

        $meta = json_decode(
            DB::table('admin_audit_logs')->where('action', 'owner.login')->orderByDesc('id')->value('metadata'),
            true
        );
        $this->assertIsArray($meta);
        $this->assertSame('totp', $meta['method'] ?? null);
    }

    public function test_recovery_code_signs_in_and_is_single_use(): void
    {
        $codes = $this->enrolledSession();

        $this->logout();
        $this->loginViaPassword();
        $this->post($this->url('/2fa/challenge'), ['code' => $codes[0]])
            ->assertRedirect($this->url('/dashboard'));
        $this->assertAuthenticatedAs(OwnerAccount::owner(), 'owner');

        // Same code must now be rejected (consumed).
        $this->logout();
        $this->loginViaPassword();
        $this->post($this->url('/2fa/challenge'), ['code' => $codes[0]])
            ->assertSessionHasErrors('code');
        $this->assertGuest('owner');

        // A different code from the same set still works.
        $this->logout();
        $this->loginViaPassword();
        $this->post($this->url('/2fa/challenge'), ['code' => $codes[3]])
            ->assertRedirect($this->url('/dashboard'));
        $this->assertAuthenticatedAs(OwnerAccount::owner(), 'owner');
    }

    public function test_challenge_and_enroll_require_pending_session(): void
    {
        $this->get($this->url('/2fa/challenge'))->assertRedirect($this->url('/login'));
        $this->get($this->url('/2fa/enroll'))->assertRedirect($this->url('/login'));
        $this->post($this->url('/2fa/challenge'), ['code' => '123456'])->assertRedirect($this->url('/login'));
    }

    public function test_challenge_locks_out_after_five_failures(): void
    {
        $this->enrolledSession();
        $this->logout();
        $this->loginViaPassword();

        $wrong = $this->wrongOtp();

        for ($i = 0; $i < 5; $i++) {
            $this->post($this->url('/2fa/challenge'), ['code' => $wrong])
                ->assertSessionHasErrors('code');
        }

        // Even the correct code is rejected while locked (checked BEFORE verifying).
        $this->post($this->url('/2fa/challenge'), ['code' => $this->otp(OwnerAccount::owner()->two_factor_secret)])
            ->assertSessionHasErrors('code');

        $this->assertGuest('owner');
    }

    public function test_regenerate_requires_valid_totp_and_rotates_codes(): void
    {
        $old = $this->enrolledSession();

        // Invalid code rejected; old codes remain valid. TASK-208: the
        // regeneration route also requires password confirmation (fresh
        // window or current_password in-request).
        $this->post($this->url('/2fa/recovery-codes/regenerate'), [
            'code' => $this->wrongOtp(),
            'current_password' => self::PASSWORD,
        ])->assertSessionHasErrors('code');

        $this->post($this->url('/2fa/recovery-codes/regenerate'), [
            'code' => $this->otp(OwnerAccount::owner()->two_factor_secret),
            'current_password' => self::PASSWORD,
        ])->assertRedirect($this->url('/2fa/recovery-codes'));

        $response = $this->get($this->url('/2fa/recovery-codes'));
        $response->assertOk();

        preg_match_all('/<code>([a-z0-9-]{14})<\/code>/', $response->getContent(), $m);
        $new = $m[1] ?? [];
        $this->assertCount(8, $new);
        $this->assertNotContains($old[0], $new);

        // Old recovery code is dead; a new one works.
        $this->logout();
        $this->loginViaPassword();
        $this->post($this->url('/2fa/challenge'), ['code' => $old[0]])
            ->assertSessionHasErrors('code');
        $this->assertGuest('owner');

        $this->logout();
        $this->loginViaPassword();
        $this->post($this->url('/2fa/challenge'), ['code' => $new[0]])
            ->assertRedirect($this->url('/dashboard'));
        $this->assertAuthenticatedAs(OwnerAccount::owner(), 'owner');

        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'owner.2fa_recovery_codes_regenerated',
            'owner_id' => 1,
        ]);
    }
}
