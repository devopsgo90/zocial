<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Owner-tunable key/value settings (MOD-15, ADS-04, SYS-03).
 *
 * Values are JSON blobs; code-level defaults live in config/admin.php and
 * this table only stores what the owner explicitly changed.
 */
class AdminSetting extends Model
{
    protected $table = 'admin_settings';

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    const CREATED_AT = null;

    protected function casts(): array
    {
        return [
            'value' => 'array',
            'updated_at' => 'datetime',
        ];
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return static::query()->find($key)?->value ?? $default;
    }

    public static function put(string $key, mixed $value): void
    {
        static::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value],
        );
    }

    public static function forget(string $key): void
    {
        static::query()->whereKey($key)->delete();
    }
}
