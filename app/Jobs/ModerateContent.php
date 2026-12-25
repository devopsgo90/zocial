<?php

namespace App\Jobs;

use App\Services\ModerationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Processes media-bearing content off the request path. The service itself is
 * fail closed: a throw becomes a flagged moderation_error row, and an item
 * that never reaches the worker is caught by zocial:moderation:sweep.
 */
final class ModerateContent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 180;

    /**
     * @var array<int, int>
     */
    public array $backoff = [10, 60, 300];

    public function __construct(
        public readonly string $type,
        public readonly int $id,
    ) {}

    public function handle(ModerationService $moderation): void
    {
        $moderation->processMedia($this->type, $this->id);
    }
}
