<?php

namespace App\Console\Commands;

use App\Services\ModerationService;
use Illuminate\Console\Command;

/**
 * Fail-closed sweep for content the queue never reached (worker down, job
 * lost, retries exhausted outside Laravel's failed path). Anything still
 * pending past the configured window is flagged manual_review for the owner.
 */
final class SweepModeration extends Command
{
    protected $signature = 'zocial:moderation:sweep';

    protected $description = 'Flag moderation items pending beyond the stale window';

    public function handle(ModerationService $moderation): int
    {
        $count = $moderation->flagStale();

        if ($count > 0) {
            $this->info("Flagged {$count} stale pending item(s) for owner review.");
        }

        return self::SUCCESS;
    }
}
