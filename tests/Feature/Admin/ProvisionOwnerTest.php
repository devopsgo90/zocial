<?php

namespace Tests\Feature\Admin;

use App\Models\OwnerAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * TASK-202: provisioning/recovery commands are the only way an owner
 * credential exists. No UI path can create one (ADM-02).
 */
class ProvisionOwnerTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'owner@example.com';

    private const PASSWORD = 'correct-horse-battery';

    public function test_provision_creates_single_owner_row_with_id_one(): void
    {
        $this->artisan('zocial:owner:provision', [
            '--email' => self::EMAIL,
            '--name' => 'Portal Owner',
            '--password' => self::PASSWORD,
        ])->assertExitCode(0);

        $this->assertTrue(OwnerAccount::provisioned());
        $owner = OwnerAccount::owner();
        $this->assertSame(1, $owner->id);
        $this->assertSame(self::EMAIL, $owner->email);
        $this->assertFalse($owner->hasTwoFactor());
        $this->assertNotNull($owner->two_factor_secret); // generated, unconfirmed -> enrollment forced on first login
        $this->assertNotSame(self::PASSWORD, $owner->password);
        $this->assertTrue(password_verify(self::PASSWORD, $owner->password));

        // 2FA secret must be encrypted at rest (model cast), not plaintext.
        $raw = DB::table('owner_accounts')->value('two_factor_secret');
        $this->assertNotSame($owner->two_factor_secret, $raw);
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'owner.provisioned',
            'owner_id' => 1,
        ]);
    }

    public function test_provision_refuses_when_owner_exists(): void
    {
        $this->artisan('zocial:owner:provision', [
            '--email' => 'first@example.com',
            '--name' => 'First Owner',
            '--password' => 'firstpass-123-xyz',
        ])->assertExitCode(0);

        $this->artisan('zocial:owner:provision', [
            '--email' => 'second@example.com',
            '--name' => 'Second Owner',
            '--password' => 'second-password-123',
        ])->assertExitCode(1);

        $this->assertSame('first@example.com', OwnerAccount::owner()->email);
        $this->assertSame(1, OwnerAccount::query()->count());
    }

    public function test_provision_rejects_short_passwords_and_bad_emails(): void
    {
        $this->artisan('zocial:owner:provision', [
            '--email' => self::EMAIL,
            '--name' => 'Portal Owner',
            '--password' => 'short',
        ])->assertExitCode(1);
        $this->assertFalse(OwnerAccount::provisioned());

        $this->artisan('zocial:owner:provision', [
            '--email' => 'not-an-email',
            '--name' => 'Portal Owner',
            '--password' => 'long-enough-123',
        ])->assertExitCode(1);
        $this->assertFalse(OwnerAccount::provisioned());
    }

    public function test_reset_password_updates_hash_and_is_idempotent_safe(): void
    {
        $this->artisan('zocial:owner:provision', [
            '--email' => self::EMAIL,
            '--name' => 'Portal Owner',
            '--password' => self::PASSWORD,
        ])->assertExitCode(0);

        $this->artisan('zocial:owner:reset-password', [
            '--email' => self::EMAIL,
            '--password' => 'brand-new-secret-456',
        ])->assertExitCode(0);

        $this->assertTrue(auth('owner')->attempt(['email' => self::EMAIL, 'password' => 'brand-new-secret-456']));
        $this->assertFalse(auth('owner')->attempt(['email' => self::EMAIL, 'password' => self::PASSWORD]));
    }

    public function test_reset_password_for_unknown_email_fails(): void
    {
        $this->artisan('zocial:owner:reset-password', [
            '--email' => 'nobody@example.com',
            '--password' => 'brand-new-secret-456',
        ])->assertExitCode(1);
    }

    public function test_reset_2fa_clears_secret_and_forces_re_enrollment(): void
    {
        $this->artisan('zocial:owner:provision', [
            '--email' => self::EMAIL,
            '--name' => 'Portal Owner',
            '--password' => self::PASSWORD,
        ])->assertExitCode(0);

        $owner = OwnerAccount::owner();
        $owner->two_factor_secret = 'JBSWY3DPEHPK3PXP';
        $owner->two_factor_recovery_codes = ['AAA', 'BBB'];
        $owner->two_factor_confirmed_at = now();
        $owner->save();

        $this->assertTrue(OwnerAccount::owner()->fresh()->hasTwoFactor());

        $this->artisan('zocial:owner:reset-2fa', [
            '--email' => self::EMAIL,
            '--force' => true,
        ])->assertExitCode(0);

        $cleared = OwnerAccount::owner()->fresh();
        $this->assertNull($cleared->two_factor_secret);
        $this->assertNull($cleared->two_factor_recovery_codes);
        $this->assertNull($cleared->two_factor_confirmed_at);
        $this->assertFalse($cleared->hasTwoFactor());
    }

    public function test_reset_2fa_aborts_without_confirmation(): void
    {
        $this->artisan('zocial:owner:provision', [
            '--email' => self::EMAIL,
            '--name' => 'Portal Owner',
            '--password' => self::PASSWORD,
        ])->assertExitCode(0);

        OwnerAccount::owner()->forceFill(['two_factor_secret' => 'ABC', 'two_factor_confirmed_at' => now()])->save();

        $this->artisan('zocial:owner:reset-2fa', ['--email' => self::EMAIL])
            ->expectsQuestion('Revoke 2FA for owner@example.com? The owner must re-enroll on next login.', '')
            ->assertExitCode(0);

        $this->assertNotNull(OwnerAccount::owner()->fresh()->two_factor_secret);
    }
}
