<?php

namespace App\Services;

use App\Models\AdDailyStat;
use App\Models\Advertisement;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * TASK-241: impression and click accounting (plan B.6 "Tracking").
 *
 * Impressions are deduplicated per ad + viewer for 30 minutes with a Redis
 * `SET NX` (Cache::add): a re-firing beacon from the same viewer cannot
 * inflate the counters within the window. Clicks are never deduplicated —
 * every click through the tracking URL counts.
 *
 * Both counters land in ad_daily_stats via an atomic upsert keyed on
 * (advertisement_id, date): concurrent beacons for the same ad and day can
 * never lose an increment to a read-modify-write race.
 */
class AdTrackingService
{
    /** Seconds an impression beacon is suppressed for the same ad + viewer. */
    public const IMPRESSION_DEDUPE_SECONDS = 1800;

    /**
     * Count one impression unless this viewer already generated one for this
     * ad inside the dedupe window. Returns whether it was recorded.
     */
    public function recordImpression(Advertisement $ad, int|string $viewerKey): bool
    {
        // Owner-tunable via the settings page (TASK-254); the constant is the
        // code default from config/admin.php.
        $window = (int) AdminRuntimeSettings::ad('impression_dedupe_seconds', self::IMPRESSION_DEDUPE_SECONDS);

        $seen = Cache::add(
            $this->dedupeKey($ad->id, $viewerKey),
            1,
            $window,
        );

        if (! $seen) {
            return false;
        }

        $this->bump($ad->id, 'impressions');

        return true;
    }

    /** Count one click on the tracking endpoint. */
    public function recordClick(Advertisement $ad): void
    {
        $this->bump($ad->id, 'clicks');
    }

    private function dedupeKey(int $adId, int|string $viewerKey): string
    {
        // Hash the viewer so the cache key never carries a raw identifier and
        // stays a fixed length whatever the key type is.
        $viewer = hash('sha256', (string) $viewerKey);

        return "zocial:ads:impression:{$adId}:{$viewer}";
    }

    /**
     * Atomic per-day upsert: insert a fresh row for today or add one to the
     * existing row. The expression references the stored row on the conflict
     * side, so parallel writers both count.
     */
    private function bump(int $adId, string $column): void
    {
        $date = now()->toDateString();

        AdDailyStat::query()->upsert(
            [
                'advertisement_id' => $adId,
                'date' => $date,
                'impressions' => $column === 'impressions' ? 1 : 0,
                'clicks' => $column === 'clicks' ? 1 : 0,
            ],
            ['advertisement_id', 'date'],
            [$column => DB::raw("ad_daily_stats.{$column} + 1")],
        );
    }
}
