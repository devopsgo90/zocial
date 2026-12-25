<?php

namespace App\Services\Moderation;

use App\Models\AdminSetting;

/**
 * Runtime moderation configuration, read from admin_settings on every pass so
 * owner edits apply without a deploy. Code defaults live in config/admin.php;
 * the table only stores explicit overrides. Every value is sanitized here —
 * this data is owner-editable and must not be able to disable a CHECK,
 * inject a negative threshold or disable all categories silently.
 */
final class ModerationSettings
{
    /**
     * @param  array<string, float>  $thresholds
     * @param  list<string>  $enabledCategories
     * @param  list<string>  $blockedDomains
     * @param  list<string>  $customTerms
     */
    public function __construct(
        public readonly array $thresholds,
        public readonly array $enabledCategories,
        public readonly bool $holdAllMedia,
        public readonly int $pendingStaleSeconds,
        public readonly string $externalProvider,
        public readonly ?string $externalApiKey,
        public readonly array $blockedDomains,
        public readonly array $customTerms,
        public readonly int $videoFrameInterval,
        public readonly int $videoMaxFrames,
    ) {}

    public static function load(): self
    {
        $defaults = config('admin.moderation');

        $thresholds = self::normalizeThresholds(
            AdminSetting::get('moderation_thresholds', $defaults['thresholds']),
            $defaults['thresholds'],
        );

        $enabled = self::normalizeEnabled(
            AdminSetting::get('moderation_enabled_categories', $defaults['enabled_categories']),
            $thresholds,
        );

        $external = (string) AdminSetting::get('moderation_external_provider', $defaults['external_provider']);
        $key = AdminSetting::get('moderation_external_key');
        $key = is_string($key) && trim($key) !== '' ? trim($key) : null;

        // D5: the external adapter is off unless the owner both enables it and
        // pastes a key. Enabled-without-key falls back to 'none', never to a
        // half-configured call.
        if ($external !== 'enabled' || $key === null) {
            $external = 'none';
        }

        return new self(
            thresholds: $thresholds,
            enabledCategories: $enabled,
            holdAllMedia: (bool) AdminSetting::get('moderation_hold_all_media', $defaults['hold_all_media']),
            pendingStaleSeconds: max(60, (int) AdminSetting::get('moderation_pending_stale_seconds', $defaults['pending_stale_seconds'])),
            externalProvider: $external,
            externalApiKey: $key,
            blockedDomains: self::normalizeDomainList(
                AdminSetting::get('moderation_blocked_domains', []),
            ),
            customTerms: self::normalizeTerms(
                AdminSetting::get('moderation_custom_terms', []),
            ),
            videoFrameInterval: max(1, (int) AdminSetting::get('moderation_video_frame_interval', $defaults['video_frame_interval'])),
            videoMaxFrames: max(1, min(30, (int) AdminSetting::get('moderation_video_max_frames', $defaults['video_max_frames']))),
        );
    }

    /**
     * @return array<string, float>
     */
    private static function normalizeThresholds(mixed $value, array $defaults): array
    {
        $thresholds = [];
        $source = is_array($value) ? $value : [];

        foreach (array_keys($defaults) as $category) {
            $raw = $source[$category] ?? $defaults[$category];
            $thresholds[$category] = is_numeric($raw)
                ? min(1.0, max(0.0, (float) $raw))
                : (float) $defaults[$category];
        }

        return $thresholds;
    }

    /**
     * @param  list<string>  $enabled
     * @param  array<string, float>  $thresholds
     * @return list<string>
     */
    private static function normalizeEnabled(mixed $enabled, array $thresholds): array
    {
        if (! is_array($enabled)) {
            return array_keys($thresholds);
        }

        $clean = [];
        foreach ($enabled as $category) {
            if (is_string($category) && array_key_exists($category, $thresholds) && ! in_array($category, $clean, true)) {
                $clean[] = $category;
            }
        }

        return $clean === [] ? array_keys($thresholds) : $clean;
    }

    /**
     * @return list<string>
     */
    private static function normalizeDomainList(mixed $domains): array
    {
        if (! is_array($domains)) {
            return [];
        }

        $clean = [];
        foreach ($domains as $domain) {
            if (! is_string($domain)) {
                continue;
            }
            $host = strtolower(preg_replace('/^https?:\/\//', '', trim($domain)) ?? '');
            $host = explode('/', $host)[0];
            if ($host !== '' && ! in_array($host, $clean, true)) {
                $clean[] = $host;
            }
        }

        return array_slice($clean, 0, 500);
    }

    /**
     * @return list<string>
     */
    private static function normalizeTerms(mixed $terms): array
    {
        if (! is_array($terms)) {
            return [];
        }

        $clean = [];
        foreach ($terms as $term) {
            if (! is_string($term)) {
                continue;
            }
            $normalized = TextNormalizer::normalize($term);
            if ($normalized !== '' && ! in_array($normalized, $clean, true)) {
                $clean[] = $normalized;
            }
        }

        return array_slice($clean, 0, 200);
    }

    /**
     * Shape for the moderation settings page. Never includes the external key.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'thresholds' => $this->thresholds,
            'enabled_categories' => $this->enabledCategories,
            'hold_all_media' => $this->holdAllMedia,
            'pending_stale_seconds' => $this->pendingStaleSeconds,
            'blocked_domains' => $this->blockedDomains,
            'custom_terms' => $this->customTerms,
            'external_provider' => $this->externalProvider,
            'external_key_configured' => $this->externalApiKey !== null,
            'video' => [
                'frame_interval' => $this->videoFrameInterval,
                'max_frames' => $this->videoMaxFrames,
            ],
        ];
    }
}
