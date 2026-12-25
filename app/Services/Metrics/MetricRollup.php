<?php

namespace App\Services\Metrics;

use App\Models\MetricSnapshot;
use Illuminate\Support\Facades\DB;

/**
 * TASK-212: rolls minute rows older than the 90-day retention window into
 * hourly rows and deletes the minutes.
 *
 * The upsert and the delete run in one transaction, so a crash mid-rollup
 * leaves the minute rows intact and the next run recomputes the same hours
 * from scratch. 1h rows carry online_users = average and online_peak = max;
 * activity columns are sums.
 */
final class MetricRollup
{
    public const RETENTION_DAYS = 90;

    /**
     * @return array{hours: int, minutes: int}
     */
    public function rollup(): array
    {
        $cutoff = now()->subDays(self::RETENTION_DAYS)->startOfHour();

        if ($cutoff->isFuture()) {
            return ['hours' => 0, 'minutes' => 0];
        }

        $rows = DB::table('metric_snapshots')
            ->where('resolution', MetricSnapshot::MINUTE)
            ->where('bucket_at', '<', $cutoff)
            ->selectRaw(
                "DATE_BIN('1 hour', bucket_at, '2000-01-01 00:00:00') as bucket_at,
                 SUM(registrations) as registrations,
                 SUM(posts) as posts,
                 SUM(likes) as likes,
                 SUM(comments) as comments,
                 SUM(shares) as shares,
                 MAX(COALESCE(online_peak, online_users)) as online_peak,
                 AVG(online_users) as online_avg"
            )
            // GROUP BY the expression, not the alias: grouping by the
            // source column would keep one row per minute.
            ->groupByRaw("DATE_BIN('1 hour', bucket_at, '2000-01-01 00:00:00')")
            ->get();

        $hours = 0;
        $minutes = 0;

        DB::transaction(function () use ($rows, $cutoff, &$hours, &$minutes): void {
            foreach ($rows as $row) {
                DB::table('metric_snapshots')->upsert(
                    [[
                        'resolution' => MetricSnapshot::HOUR,
                        'bucket_at' => $row->bucket_at,
                        'online_users' => $row->online_avg === null ? null : (int) round((float) $row->online_avg),
                        'online_peak' => $row->online_peak === null ? null : (int) $row->online_peak,
                        'registrations' => (int) $row->registrations,
                        'posts' => (int) $row->posts,
                        'likes' => (int) $row->likes,
                        'comments' => (int) $row->comments,
                        'shares' => (int) $row->shares,
                    ]],
                    ['resolution', 'bucket_at'],
                    [
                        'online_users' => DB::raw('EXCLUDED.online_users'),
                        'online_peak' => DB::raw('EXCLUDED.online_peak'),
                        'registrations' => DB::raw('EXCLUDED.registrations'),
                        'posts' => DB::raw('EXCLUDED.posts'),
                        'likes' => DB::raw('EXCLUDED.likes'),
                        'comments' => DB::raw('EXCLUDED.comments'),
                        'shares' => DB::raw('EXCLUDED.shares'),
                    ]
                );

                $hours++;
            }

            $minutes = (int) DB::table('metric_snapshots')
                ->where('resolution', MetricSnapshot::MINUTE)
                ->where('bucket_at', '<', $cutoff)
                ->delete();
        });

        return ['hours' => $hours, 'minutes' => $minutes];
    }
}