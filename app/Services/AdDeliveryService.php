<?php

namespace App\Services;

use App\Enums\AdPlacement;
use App\Models\Advertisement;
use Illuminate\Support\Facades\Cache;

/**
 * TASK-240: query-time ad delivery (plan B.6).
 *
 * Eligibility (active AND started AND not ended) is evaluated when the list is
 * built, never by a cron flag; the per-placement result is cached for 30
 * seconds and every admin mutation flushes it, so schedule boundaries and
 * owner edits take effect within one cache window (immediately after a
 * mutation). Multiple eligible creatives for one placement rotate evenly via a
 * per-placement round-robin counter.
 */
class AdDeliveryService
{
    /** Seconds an eligible list stays cached per placement. */
    public const TTL = 30;

    /**
     * Delivery payload for one placement, rotated. Returns at most `$count`
     * minimal ad arrays (no file paths — media is streamed by the media route).
     *
     * @return array<int, array<string, mixed>>
     */
    public function forPlacement(AdPlacement|string $placement, int $count = 1): array
    {
        $value = $placement instanceof AdPlacement ? $placement->value : $placement;

        $ads = Cache::remember($this->listKey($value), self::TTL, fn (): array => Advertisement::query()
            ->eligible()
            ->forPlacement($value)
            ->latest('starts_at')
            ->orderByDesc('id')
            ->get(['id', 'title', 'description', 'format', 'placement', 'destination_url', 'width', 'height', 'duration_seconds', 'starts_at', 'ends_at'])
            ->map(fn (Advertisement $ad): array => [
                'id' => $ad->id,
                'title' => $ad->title,
                'description' => $ad->description,
                'format' => $ad->format->value,
                'placement' => $ad->placement->value,
                'destination_url' => $ad->destination_url,
                'width' => $ad->width,
                'height' => $ad->height,
                'duration_seconds' => $ad->duration_seconds,
                'starts_at' => $ad->starts_at?->toIso8601String(),
                'ends_at' => $ad->ends_at?->toIso8601String(),
            ])
            ->all());

        if (! is_array($ads) || $ads === [] || $count < 1) {
            return [];
        }

        $pool = count($ads);
        $offset = $this->rotateOffset($value, $pool);

        return array_map(
            fn (int $i): array => $ads[($offset + $i) % $pool],
            range(0, min($count, $pool) - 1),
        );
    }

    /**
     * Drop every per-placement cache. Call after any create/update/status/
     * delete so a schedule or activation change is visible at once.
     */
    public function flush(): void
    {
        foreach (AdPlacement::cases() as $case) {
            Cache::forget($this->listKey($case->value));
        }
    }

    private function listKey(string $placement): string
    {
        return "zocial:ads:eligible:{$placement}";
    }

    private function rotateOffset(string $placement, int $poolSize): int
    {
        $key = "zocial:ads:rotate:{$placement}";

        if (Cache::get($key) === null) {
            Cache::put($key, 0, self::TTL * 10);
        }

        return (int) Cache::increment($key) % $poolSize;
    }
}
