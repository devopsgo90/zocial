<?php

namespace App\Services;

use App\Models\AdminSetting;

/**
 * TASK-254 (SYS-03): runtime-overridable admin settings.
 *
 * config/admin.php holds code defaults; the owner settings page stores
 * overrides in admin_settings under a few grouped keys. Every consumer reads
 * through here so a saved change takes effect without a deploy, and the
 * resolution order (database over config over hard default) lives in exactly
 * one place.
 */
class AdminRuntimeSettings
{
    public const KEY_POLL = 'admin.poll';

    public const KEY_ONLINE_TIMEOUT = 'admin.online_timeout';

    public const KEY_ADS = 'ads.limits';

    public const KEY_IP_ALLOWLIST = 'admin.ip_allowlist';

    /** Refresh cadences in seconds: online / activity / charts. */
    public static function poll(): array
    {
        $defaults = (array) config('admin.poll');
        $saved = (array) AdminSetting::get(self::KEY_POLL, []);

        return [
            'online' => self::intRange($saved['online'] ?? null, $defaults['online'], 5, 3600),
            'activity' => self::intRange($saved['activity'] ?? null, $defaults['activity'], 5, 3600),
            'charts' => self::intRange($saved['charts'] ?? null, $defaults['charts'], 10, 86400),
        ];
    }

    public static function onlineTimeout(): int
    {
        return self::intRange(
            AdminSetting::get(self::KEY_ONLINE_TIMEOUT),
            (int) config('admin.online_timeout', 120),
            15,
            86400,
        );
    }

    /** Advertisement limits (sizes, durations, rotation cadence). */
    public static function ads(): array
    {
        $defaults = (array) config('admin.ads');
        $saved = (array) AdminSetting::get(self::KEY_ADS, []);

        return array_merge($defaults, array_filter([
            'banner_max_bytes' => self::intRange($saved['banner_max_bytes'] ?? null, null, 10_240, 104_857_600),
            'video_max_bytes' => self::intRange($saved['video_max_bytes'] ?? null, null, 10_240, 524_288_000),
            'video_max_seconds' => self::intRange($saved['video_max_seconds'] ?? null, null, 1, 600),
            'total_quota_bytes' => self::intRange($saved['total_quota_bytes'] ?? null, null, 1_048_576, 10_737_418_240),
            'impression_dedupe_seconds' => self::intRange($saved['impression_dedupe_seconds'] ?? null, null, 60, 86_400),
            'feed_every_n_posts' => self::intRange($saved['feed_every_n_posts'] ?? null, null, 1, 50),
        ], fn ($v) => $v !== null));
    }

    public static function ad(string $key, mixed $default = null): mixed
    {
        return self::ads()[$key] ?? $default;
    }

    /**
     * IP allowlist; an empty saved list means "disabled" (same semantics as
     * the config default) — the settings page writes [] to clear it.
     *
     * @return list<string>
     */
    public static function ipAllowlist(): array
    {
        $saved = AdminSetting::get(self::KEY_IP_ALLOWLIST);

        if (! is_array($saved)) {
            return (array) config('admin.ip_allowlist', []);
        }

        return array_values(array_filter(array_map(
            fn ($ip): string => trim((string) $ip),
            $saved,
        ), fn (string $ip): bool => $ip !== ''));
    }

    /** Snapshot of everything the settings page edits, for rendering. */
    public static function all(): array
    {
        return [
            'poll' => self::poll(),
            'online_timeout' => self::onlineTimeout(),
            'ads' => self::ads(),
            'ip_allowlist' => self::ipAllowlist(),
            'defaults' => [
                'poll' => (array) config('admin.poll'),
                'online_timeout' => (int) config('admin.online_timeout', 120),
                'ads' => (array) config('admin.ads'),
                'ip_allowlist' => (array) config('admin.ip_allowlist', []),
            ],
        ];
    }

    private static function intRange(mixed $value, ?int $fallback, int $min, int $max): ?int
    {
        if ($value === null || $value === '') {
            return $fallback;
        }

        if (! is_numeric($value)) {
            return $fallback;
        }

        $int = (int) $value;

        return max($min, min($max, $int));
    }
}
