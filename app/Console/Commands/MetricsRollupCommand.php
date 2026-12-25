<?php

namespace App\Console\Commands;

use App\Services\Metrics\MetricRollup;
use Illuminate\Console\Command;

/**
 * TASK-212: hourly rollup of minute rows older than 90 days. Scheduled
 * hourly; the sampler only writes the current minute.
 */
class MetricsRollupCommand extends Command
{
    protected $signature = 'zocial:metrics:rollup';

    protected $description = 'Roll minute metrics older than 90 days into hourly rows';

    public function handle(MetricRollup $rollup): int
    {
        $result = $rollup->rollup();

        $this->info("rolled up {$result['hours']} hour(s), deleted {$result['minutes']} minute row(s)");

        return self::SUCCESS;
    }
}