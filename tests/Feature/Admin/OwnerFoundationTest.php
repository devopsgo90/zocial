<?php

namespace Tests\Feature\Admin;

use App\Models\AdminAuditLog;
use App\Models\AdminSetting;
use App\Models\OwnerAccount;
use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * TASK-199: owner foundation — owner_accounts, admin_audit_logs,
 * admin_settings and the dedicated `owner` guard (ADM-01, ADM-03).
 */
class OwnerFoundationTest extends TestCase
{
    use RefreshDatabase;

    private function makeOwner(array $attributes = []): OwnerAccount
    {
        $owner = new OwnerAccount($attributes + [
            'name' => 'Portal Owner',
            'email' => 'owner@zocial.local',
            'password' => 'correct-horse-battery',
        ]);
        $owner->id = 1;
        $owner->save();

        return $owner;
    }

    public function test_owner_accounts_table_exists_with_expected_columns(): void
    {
        foreach (['owner_accounts', 'admin_audit_logs', 'admin_settings'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "missing table {$table}");
        }

        $this->assertTrue(Schema::hasColumn('owner_accounts', 'two_factor_secret'));
        $this->assertTrue(Schema::hasColumn('owner_accounts', 'two_factor_recovery_codes'));
        $this->assertTrue(Schema::hasColumn('admin_audit_logs', 'metadata'));
        $this->assertFalse(Schema::hasColumn('admin_audit_logs', 'updated_at'));
    }

    public function test_database_rejects_a_second_owner_row(): void
    {
        $this->makeOwner();

        // Sequence-assigned id (2) must fail CHECK (id = 1).
        $this->expectException(QueryException::class);
        DB::table('owner_accounts')->insert([
            'name' => 'Intruder',
            'email' => 'intruder@zocial.local',
            'password' => 'x',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_owner_password_is_hashed_and_two_factor_secrets_encrypted_at_rest(): void
    {
        $this->makeOwner(['password' => 'correct-horse-battery']);

        $raw = DB::table('owner_accounts')->where('id', 1)->first();
        $this->assertNotSame('correct-horse-battery', $raw->password);
        $this->assertTrue(Hash::check('correct-horse-battery', $raw->password));

        $owner = OwnerAccount::owner();
        $owner->two_factor_secret = 'JBSWY3DPEHPK3PXP';
        $owner->two_factor_recovery_codes = ['CODE-ONE', 'CODE-TWO'];
        $owner->save();

        $raw = DB::table('owner_accounts')->where('id', 1)->first();
        $this->assertStringNotContainsString('JBSWY3DPEHPK3PXP', (string) $raw->two_factor_secret);
        $this->assertStringNotContainsString('CODE-ONE', (string) $raw->two_factor_recovery_codes);

        $fresh = OwnerAccount::owner()->fresh();
        $this->assertSame('JBSWY3DPEHPK3PXP', $fresh->two_factor_secret);
        $this->assertSame(['CODE-ONE', 'CODE-TWO'], $fresh->two_factor_recovery_codes);
    }

    public function test_recovery_codes_are_single_use(): void
    {
        $owner = $this->makeOwner();
        // Recovery codes are stored bcrypt-hashed (TASK-204 format).
        $owner->two_factor_recovery_codes = app(TwoFactorService::class)
            ->hashRecoveryCodes(['AAA', 'BBB']);
        $owner->save();

        $this->assertTrue($owner->useRecoveryCode('AAA'));
        $remaining = $owner->fresh()->two_factor_recovery_codes;
        $this->assertCount(1, $remaining);
        $this->assertTrue(Hash::check('BBB', $remaining[0]));
        $this->assertFalse($owner->fresh()->useRecoveryCode('AAA'));
    }

    public function test_secrets_and_password_are_hidden_from_array_serialization(): void
    {
        $this->makeOwner();
        $array = OwnerAccount::owner()->toArray();

        foreach (['password', 'two_factor_secret', 'two_factor_recovery_codes'] as $secret) {
            $this->assertArrayNotHasKey($secret, $array);
        }
    }

    public function test_owner_guard_authenticates_only_owner_accounts(): void
    {
        $this->makeOwner();

        // A social users row can never pass the owner guard: the provider
        // only looks at owner_accounts, so this email has no owner row.
        $user = User::factory()->create([
            'email' => 'portal-impersonator@zocial.local',
            'password' => 'correct-horse-battery',
        ]);

        $this->assertFalse(Auth::guard('owner')->attempt([
            'email' => $user->email,
            'password' => 'correct-horse-battery',
        ]));

        // The reverse: owner credentials are not a web-guard identity either.
        $this->assertFalse(Auth::guard('web')->attempt([
            'email' => 'owner@zocial.local',
            'password' => 'correct-horse-battery',
        ]));

        $this->assertTrue(Auth::guard('owner')->attempt([
            'email' => 'owner@zocial.local',
            'password' => 'correct-horse-battery',
        ]));
        $this->assertSame(1, Auth::guard('owner')->id());
        $this->assertInstanceOf(OwnerAccount::class, Auth::guard('owner')->user());

        // Web guard is untouched by owner login and vice versa.
        $this->assertNull(Auth::guard('web')->user());
    }

    public function test_admin_settings_round_trip(): void
    {
        AdminSetting::put('online_timeout', 240);
        $this->assertSame(240, AdminSetting::get('online_timeout'));

        AdminSetting::put('moderation.categories', ['nudity' => true, 'hate' => false]);
        $this->assertSame(['nudity' => true, 'hate' => false], AdminSetting::get('moderation.categories'));

        AdminSetting::put('online_timeout', 300);
        $this->assertSame(300, AdminSetting::get('online_timeout'));

        AdminSetting::forget('online_timeout');
        $this->assertSame(120, AdminSetting::get('online_timeout', 120));
    }

    public function test_audit_log_rows_are_append_only(): void
    {
        $this->makeOwner();

        $log = AdminAuditLog::create([
            'owner_id' => 1,
            'action' => 'owner.login',
            'metadata' => ['attempt' => 2],
            'ip' => '203.0.113.9',
            'user_agent' => 'Mozilla/5.0',
        ]);

        $this->assertNotNull($log->created_at);
        $this->assertArrayHasKey('attempt', $log->metadata);
        // Append-only shape: there is no updated_at column to mutate through.
        $this->assertFalse(Schema::hasColumn('admin_audit_logs', 'updated_at'));
        $this->assertNull($log->updated_at);
    }

    public function test_admin_migrations_roll_back_and_forward_cleanly(): void
    {
        $files = [
            database_path('migrations/2026_12_25_000100_create_owner_accounts_table.php'),
            database_path('migrations/2026_12_25_000110_create_admin_audit_logs_table.php'),
            database_path('migrations/2026_12_25_000120_create_admin_settings_table.php'),
        ];

        foreach (array_slice($files, 2) as $file) {
            (require $file)->down();
        }
        (require $files[1])->down();
        (require $files[0])->down();

        $this->assertFalse(Schema::hasTable('admin_settings'));
        $this->assertFalse(Schema::hasTable('admin_audit_logs'));
        $this->assertFalse(Schema::hasTable('owner_accounts'));

        // Existing platform tables were never touched (additive-only rule).
        $this->assertTrue(Schema::hasTable('users'));
        $this->assertTrue(Schema::hasTable('posts'));

        foreach ($files as $file) {
            (require $file)->up();
        }
        $this->assertTrue(Schema::hasTable('owner_accounts'));
        $this->assertTrue(Schema::hasTable('admin_audit_logs'));
        $this->assertTrue(Schema::hasTable('admin_settings'));
    }
}
