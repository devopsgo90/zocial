<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Hash;

/**
 * The single Zocial owner credential (ADM-01/ADM-03).
 *
 * Deliberately NOT a row in `users`: a social account can never escalate
 * itself into the portal, and PostgreSQL rejects a second row via
 * CHECK (id = 1). Provisioning happens only through
 * php artisan zocial:owner:provision.
 */
class OwnerAccount extends Authenticatable
{
    use HasFactory;

    protected $table = 'owner_accounts';

    /**
     * The primary key is the constant 1, never taken from a sequence:
     * CHECK (id = 1) would reject any auto-assigned second id anyway.
     * zocial:owner:provision inserts id=1 explicitly.
     */
    public $incrementing = false;

    protected $keyType = 'int';

    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:json',
            'two_factor_confirmed_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    /** The one and only owner, or null when not provisioned yet. */
    public static function owner(): ?self
    {
        return static::query()->find(1);
    }

    /** True once zocial:owner:provision has run. */
    public static function provisioned(): bool
    {
        return static::query()->whereKey(1)->exists();
    }

    public function hasTwoFactor(): bool
    {
        return $this->two_factor_secret !== null
            && $this->two_factor_confirmed_at !== null;
    }

    /**
     * Consume a recovery code (single-use, bcrypt-hashed at rest).
     * Returns true when the given code matched and was removed.
     */
    public function useRecoveryCode(string $code): bool
    {
        $codes = collect($this->two_factor_recovery_codes ?? []);

        foreach ($codes as $index => $stored) {
            if (Hash::check($code, (string) $stored)) {
                $codes->forget($index);
                $this->two_factor_recovery_codes = $codes->values()->all();
                $this->save();

                return true;
            }
        }

        return false;
    }
}
