<?php

namespace App\Models;

/**
 * Read model for one row of `metric_snapshots`.
 *
 * Deliberately not an Eloquent model: the primary key is composite
 * (resolution, bucket_at) and every write is a query-builder upsert, so
 * there is no single-key Eloquent model to bind. The row shape is the
 * contract shared with MetricsService and TimeSeriesService.
 *
 *   1m rows: online_users = online sample at that minute, online_peak = same
 *   1h rows: online_users = average, online_peak = maximum (TASK-212 rollup)
 */
final class MetricSnapshot
{
    public const MINUTE = '1m';

    public const HOUR = '1h';

    public const RESOLUTIONS = [self::MINUTE, self::HOUR];

    public const ACTIVITY_COLUMNS = [
        'registrations',
        'posts',
        'likes',
        'comments',
        'shares',
    ];

    /**
     * @param  array<string, mixed>  $row
     */
    public static function onlineValue(array $row): ?int
    {
        $value = $row['online_peak'] ?? $row['online_users'] ?? null;

        return $value === null ? null : (int) $value;
    }

    /**
     * @param  array<string, mixed>  $row
     *
     * @return array<string, mixed>
     */
    public static function toArray(array $row): array
    {
        $bucket = $row['bucket_at'] ?? null;
        if ($bucket instanceof \DateTimeInterface) {
            $bucket = $bucket->format('Y-m-d\TH:i:s\Z');
        } elseif ($bucket !== null) {
            $bucket = (string) $bucket;
        }

        return [
            'resolution' => (string) $row['resolution'],
            'bucket_at' => $bucket,
            'online_users' => $row['online_users'] === null ? null : (int) $row['online_users'],
            'online_peak' => $row['online_peak'] === null ? null : (int) $row['online_peak'],
            'registrations' => (int) $row['registrations'],
            'posts' => (int) $row['posts'],
            'likes' => (int) $row['likes'],
            'comments' => (int) $row['comments'],
            'shares' => (int) $row['shares'],
        ];
    }
}