<?php

namespace App\Console\Commands;

use App\Models\MetricSnapshot;
use App\Services\Metrics\MetricRollup;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * TASK-212: one-off historical backfill from real created_at values.
 *
 * Writes 1m rows (and 1h aggregates) only for buckets that actually had
 * activity; heartbeats are never stored as rows. online_users stays NULL
 * for anything before presence existed. Existing rows are never
 * overwritten (insertOrIgnore), so running the command twice is a no-op
 * and a later sample is not clobbered. Pass --reseed to replace activity
 * counts in rows that already exist (e.g. after the sampler missed a
 * minute) while keeping any sampled online values. Minutes older than the
 * 90-day window are then handed to MetricRollup.
 */
class MetricsBackfill extends Command
{
    protected $signature = 'zocial:metrics:backfill {--days=90 : How many days of history to reconstruct} {--dry-run : Report the rows without writing} {--reseed : Replace activity counts in existing rows instead of skipping them}';

    protected $description = 'Backfill metric_snapshots from created_at values (online stays NULL)';

    public function handle(MetricRollup $rollup): int
    {
        $days = max(1, (int) $this->option('days'));
        $start = now()->subDays($days)->startOfMinute();
        $end = now()->startOfMinute();

        $buckets = [];

        $tables = [
            'registrations' => 'users',
            'posts' => 'posts',
            'likes' => 'likes',
            'comments' => 'comments',
            'shares' => 'shares',
        ];

        foreach ($tables as $column => $table) {
            $rows = DB::table($table)
                ->selectRaw("DATE_BIN('1 minute', created_at, '2000-01-01 00:00:00') as bucket_at, COUNT(*) as total")
                ->whereBetween('created_at', [$start, $end])
                ->groupBy('bucket_at')
                ->get();

            foreach ($rows as $row) {
                $bucket = $this->bucketAt((string) $row->bucket_at);
                $buckets[$bucket->getTimestamp()] ??= array_fill_keys(MetricSnapshot::ACTIVITY_COLUMNS, 0);
                $buckets[$bucket->getTimestamp()][$column] = (int) $row->total;
            }
        }

        if ($buckets === []) {
            $this->info('No activity in the selected window.');

            return self::SUCCESS;
        }

        $minutes = [];
        $hours = [];

        foreach ($buckets as $timestamp => $counts) {
            $bucket = Carbon::createFromTimestampUTC((int) $timestamp);
            $hour = $bucket->copy()->startOfHour();

            $minutes[$bucket->format('Y-m-d H:i:s')] = [
                'resolution' => MetricSnapshot::MINUTE,
                'bucket_at' => $bucket,
                'online_users' => null,
                'online_peak' => null,
                ...$counts,
            ];

            $hourKey = $hour->format('Y-m-d H:i:s');
            $hours[$hourKey] ??= [
                'resolution' => MetricSnapshot::HOUR,
                'bucket_at' => $hour,
                'online_users' => null,
                'online_peak' => null,
                ...array_fill_keys(MetricSnapshot::ACTIVITY_COLUMNS, 0),
            ];

            foreach (MetricSnapshot::ACTIVITY_COLUMNS as $column) {
                $hours[$hourKey][$column] += $counts[$column] ?? 0;
            }
        }

        if ($this->option('dry-run')) {
            $this->line(sprintf(
                '[dry-run] %d minute row(s), %d hour row(s) for %s..%s',
                count($minutes),
                count($hours),
                $start->toIso8601String(),
                $end->toIso8601String()
            ));

            return self::SUCCESS;
        }

        foreach (array_chunk(array_values($minutes), 500) as $chunk) {
            $this->writeRows($chunk);
        }

        foreach (array_chunk(array_values($hours), 500) as $chunk) {
            $this->writeRows($chunk);
        }

        $rolled = $rollup->rollup();

        $this->info(sprintf(
            'backfilled %d minute row(s) and %d hour row(s); rolled up %d hour(s), deleted %d minute(s)',
            count($minutes),
            count($hours),
            $rolled['hours'],
            $rolled['minutes']
        ));

        return self::SUCCESS;
    }

    private function writeRows(array $rows): void
    {
        if ($this->option('reseed')) {
            DB::table('metric_snapshots')->upsert($rows, ['resolution', 'bucket_at'], [
                'online_users' => DB::raw('COALESCE(metric_snapshots.online_users, EXCLUDED.online_users)'),
                'online_peak' => DB::raw('COALESCE(metric_snapshots.online_peak, EXCLUDED.online_peak)'),
                'registrations' => DB::raw('EXCLUDED.registrations'),
                'posts' => DB::raw('EXCLUDED.posts'),
                'likes' => DB::raw('EXCLUDED.likes'),
                'comments' => DB::raw('EXCLUDED.comments'),
                'shares' => DB::raw('EXCLUDED.shares'),
            ]);

            return;
        }

        DB::table('metric_snapshots')->insertOrIgnore($rows);
    }

    private function bucketAt(string $value): Carbon
    {
        return Carbon::createFromFormat('Y-m-d H:i:s', $value, 'UTC') ?: Carbon::parse($value, 'UTC');
    }
}