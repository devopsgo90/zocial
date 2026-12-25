<?php

namespace App\Services\Metrics;

use App\Models\MetricSnapshot;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * TASK-214: range -> bucket interval mapping and time-series queries.
 *
 * Buckets are aligned with PostgreSQL date_bin (origin 2000-01-01 UTC), so
 * the client and the database agree on every boundary. Missing buckets are
 * returned as null, never 0, so charts draw a gap instead of a fake zero.
 *
 * Storage: 1m rows for the 90-day retention window, 1h rows archived by
 * MetricRollup. Ranges inside 90 days read 1m; older custom ranges read 1h.
 */
final class TimeSeriesService
{
    private const EPOCH = '2000-01-01 00:00:00';

    private const RANGES = [
        '1h' => ['interval' => '1 minute', 'seconds' => 3600],
        '6h' => ['interval' => '5 minutes', 'seconds' => 3600 * 6],
        '24h' => ['interval' => '15 minutes', 'seconds' => 86400],
        '7d' => ['interval' => '1 hour', 'seconds' => 86400 * 7],
        '30d' => ['interval' => '1 day', 'seconds' => 86400 * 30],
        '90d' => ['interval' => '1 day', 'seconds' => 86400 * 90],
    ];

    private const CUSTOM_STEPS = [
        '1 minute' => 60,
        '5 minutes' => 300,
        '15 minutes' => 900,
        '1 hour' => 3600,
        '1 day' => 86400,
        '7 days' => 604800,
    ];

    public const METRICS = ['online', 'registrations', 'posts', 'likes', 'comments', 'shares'];

    private const ACTIVITY = ['registrations', 'posts', 'likes', 'comments', 'shares'];

    /**
     * @return array<string, mixed>
     */
    public function get(string $range, string $metric, ?string $from = null, ?string $to = null): array
    {
        if (! in_array($metric, self::METRICS, true)) {
            throw ValidationException::withMessages(['metric' => 'Unknown metric.']);
        }

        $now = now();

        if (array_key_exists($range, self::RANGES)) {
            $start = $now->copy()->subSeconds(self::RANGES[$range]['seconds']);
            $end = $now;
            $interval = self::RANGES[$range]['interval'];
            $source = MetricSnapshot::MINUTE;
        } else {
            $start = Carbon::parse((string) $from);
            $end = Carbon::parse((string) $to);

            if ($start->gte($end)) {
                throw ValidationException::withMessages(['from' => 'Start must be before end.']);
            }

            if ($end->gt($now)) {
                throw ValidationException::withMessages(['to' => 'Range cannot be in the future.']);
            }

            if ($start->lt($now->copy()->subDays(366))) {
                throw ValidationException::withMessages(['from' => 'Range cannot be older than 366 days.']);
            }

            $duration = $start->diffInSeconds($end);
            $interval = null;

            foreach (self::CUSTOM_STEPS as $label => $seconds) {
                if (intdiv($duration, $seconds) + 1 <= 200) {
                    $interval = $label;
                    break;
                }
            }

            if ($interval === null) {
                throw ValidationException::withMessages(['range' => 'Custom range needs more than 200 points; narrow it.']);
            }

            $source = $start->lt($now->copy()->subDays(90)) ? MetricSnapshot::HOUR : MetricSnapshot::MINUTE;
        }

        $step = (int) $this->stepSeconds($interval);
        $first = $this->alignedBucket($start, $interval);
        $last = $this->alignedBucket($end, $interval);

        $rows = DB::table('metric_snapshots')
            ->where('resolution', $source)
            ->where('bucket_at', '>=', $first)
            ->where('bucket_at', '<=', $last)
            ->selectRaw(
                "DATE_BIN('{$interval}', bucket_at, '2000-01-01 00:00:00') as bucket_at,
                 SUM(registrations) as registrations,
                 SUM(posts) as posts,
                 SUM(likes) as likes,
                 SUM(comments) as comments,
                 SUM(shares) as shares,
                 MAX(COALESCE(online_peak, online_users)) as online"
            )
            // GROUP BY the expression, not the alias: grouping by the
            // source column would keep one row per minute. The interval is
            // a fixed internal label, never user input.
            ->groupByRaw("DATE_BIN('{$interval}', bucket_at, '2000-01-01 00:00:00')")
            ->get();

        $byBucket = [];
        foreach ($rows as $row) {
            $byBucket[$this->bucketKey((string) $row->bucket_at)] = $row;
        }

        $points = [];
        $onlinePairs = [];
        $cursor = $first->copy();

        while ($cursor->lte($last)) {
            $row = $byBucket[$this->bucketKey($cursor->format('Y-m-d H:i:s'))] ?? null;
            $value = null;

            if ($row !== null) {
                $value = $metric === 'online'
                    ? (int) $row->online
                    : (int) $row->{$metric};
            }

            $points[] = [
                'bucket' => $cursor->toIso8601String(),
                'value' => $value,
            ];

            if ($row !== null && $row->online !== null) {
                $onlinePairs[] = ['value' => (int) $row->online, 'bucket' => $cursor->toIso8601String()];
            }

            $cursor->addSeconds($step);
        }

        $totals = array_fill_keys(self::ACTIVITY, 0);
        foreach ($byBucket as $row) {
            foreach (self::ACTIVITY as $column) {
                $totals[$column] += (int) $row->{$column};
            }
        }

        return [
            'range' => $range,
            'from' => $start->toIso8601String(),
            'to' => $end->toIso8601String(),
            'metric' => $metric,
            'bucket_interval' => $interval,
            'source_resolution' => $source,
            'points' => $points,
            'totals' => $totals,
            'peak' => $this->extremum($points, true),
            'lowest' => $this->extremum($points, false),
            'online_peak' => $this->extremum($onlinePairs, true),
            'online_lowest' => $this->extremum($onlinePairs, false),
            'generated_at' => now()->toIso8601String(),
        ];
    }

    private function alignedBucket(Carbon $date, string $interval): Carbon
    {
        $bucket = DB::selectOne(
            'SELECT DATE_BIN(?, ?::timestamp, ?::timestamp) as bucket',
            [$interval, $date->format('Y-m-d H:i:s'), self::EPOCH]
        );

        return Carbon::createFromFormat('Y-m-d H:i:s', (string) $bucket->bucket, 'UTC') ?: $date->copy();
    }

    private function stepSeconds(string $interval): int
    {
        return [
            '1 minute' => 60,
            '5 minutes' => 300,
            '15 minutes' => 900,
            '1 hour' => 3600,
            '1 day' => 86400,
            '7 days' => 604800,
        ][$interval] ?? 60;
    }

    /**
     * @param  list<array{bucket: string, value: int|null}>  $points
     * @return array{value: int, bucket: string}|null
     */
    private function extremum(array $points, bool $highest): ?array
    {
        $best = null;

        foreach ($points as $point) {
            if ($point['value'] === null) {
                continue;
            }

            if ($best === null || ($highest ? $point['value'] > $best['value'] : $point['value'] < $best['value'])) {
                $best = $point;
            }
        }

        return $best;
    }

    private function bucketKey(string $value): string
    {
        $carbon = Carbon::createFromFormat('Y-m-d H:i:s', $value, 'UTC');

        return $carbon ? $carbon->format('Y-m-d H:i:s') : $value;
    }
}