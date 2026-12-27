<?php

namespace App\Console\Commands;

use App\Models\MetricSnapshot;
use App\Services\Metrics\PresenceTracker;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * TASK-212: one row per minute, upserted by (resolution, bucket_at).
 *
 * Activity counts are events created inside the last completed minute;
 * online is the presence ZSET at sample time. The scheduler runs at the
 * start of a minute, so sampling the minute in progress would miss every
 * event after the sample instant. Re-running the command for the same
 * minute updates the row instead of inserting a second one, so a scheduler
 * retry cannot double-count history.
 */
class MetricsSample extends Command
{
    protected $signature = 'zocial:metrics:sample {--dry-run : Report the counts without writing}';

    protected $description = 'Sample the last completed minute into metric_snapshots (1m)';

    public function handle(PresenceTracker $presence): int
    {
        $bucket = now()->subMinute()->startOfMinute();
        $end = now()->startOfMinute();

        $counts = [
            'registrations' => DB::table('users')->whereBetween('created_at', [$bucket, $end])->count(),
            'posts' => DB::table('posts')->whereBetween('created_at', [$bucket, $end])->count(),
            'likes' => DB::table('likes')->whereBetween('created_at', [$bucket, $end])->count(),
            'comments' => DB::table('comments')->whereBetween('created_at', [$bucket, $end])->count(),
            'shares' => DB::table('shares')->whereBetween('created_at', [$bucket, $end])->count(),
        ];

        $online = $presence->online();

        $summary = sprintf(
            'registrations=%d posts=%d likes=%d comments=%d shares=%d',
            $counts['registrations'],
            $counts['posts'],
            $counts['likes'],
            $counts['comments'],
            $counts['shares']
        );

        if ($this->option('dry-run')) {
            $this->line('[dry-run] '.$summary.' online='.$online);

            return self::SUCCESS;
        }

        $row = [
            'resolution' => MetricSnapshot::MINUTE,
            'bucket_at' => $bucket,
            'online_users' => $online,
            'online_peak' => $online,
            ...$counts,
        ];

        DB::table('metric_snapshots')->upsert(
            [$row],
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

        $this->info('sampled '.$bucket->toIso8601String().' '.$summary.' online='.$online);

        return self::SUCCESS;
    }
}