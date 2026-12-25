<?php

namespace App\Console\Commands;

use App\Models\Comment;
use App\Models\Post;
use App\Services\Moderation\ModerationInput;
use App\Services\Moderation\ModerationPipeline;
use App\Services\Moderation\ModerationSettings;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * TASK-235: re-run the local text rules over pre-existing content.
 *
 * Dry run by default: it lists hits and changes nothing. --flag flips only
 * items that reach a threshold, and records a rescan_hit event. Existing
 * content is 'approved' by default (D6), so this is a review aid, not a
 * surprise moderation pass.
 */
final class RescanModeration extends Command
{
    protected $signature = 'zocial:moderation:rescan
                            {--flag : Apply flagged status to hits (default: dry run)}
                            {--limit=1000 : Maximum items to scan}';

    protected $description = 'List text-rule moderation hits on existing posts/comments';

    public function handle(ModerationPipeline $pipeline): int
    {
        $settings = ModerationSettings::load();
        $apply = (bool) $this->option('flag');
        $limit = (int) $this->option('limit');

        $scanned = 0;
        $hits = 0;

        $scan = function (
            string $type,
            string $textColumn,
            Builder $query,
            string $keyName = 'id',
        ) use ($pipeline, $settings, $apply, &$scanned, &$hits): void {
            $query->chunkById(200, function ($items) use ($pipeline, $settings, $type, $textColumn, $apply, &$scanned, &$hits) {
                foreach ($items as $item) {
                    if ($scanned >= $this->option('limit')) {
                        return false;
                    }

                    $scanned++;

                    $text = (string) $item->{$textColumn};
                    $input = new ModerationInput(text: $text);
                    $result = $pipeline->analyze($input, $settings);
                    $decision = $pipeline->decide($result, $settings, $input);

                    if ($decision->status !== 'flagged') {
                        continue;
                    }

                    $hits++;

                    $this->line(sprintf(
                        '%s #%d (%s) risk %.2f: %s',
                        $type,
                        $item->getKey(),
                        $item->user_id,
                        $decision->riskScore,
                        implode(', ', $decision->categories),
                    ));

                    if ($apply) {
                        DB::transaction(function () use ($item, $decision, $result) {
                            $item->forceFill(['moderation_status' => 'flagged'])->save();

                            $moderation = $item->moderation()->firstOrCreate(
                                [
                                    'moderatable_type' => $item->getMorphClass(),
                                    'moderatable_id' => $item->getKey(),
                                ],
                                [
                                    'status' => 'pending',
                                    'categories' => [],
                                    'risk_score' => 0,
                                    'decided_by_owner' => false,
                                ],
                            );

                            $moderation->fill([
                                'status' => 'flagged',
                                'categories' => $decision->categories,
                                'risk_score' => round($decision->riskScore, 3),
                                'provider' => $result->provider,
                                'decided_by_owner' => false,
                                'decision_note' => $decision->reason,
                            ])->save();

                            $moderation->events()->create([
                                'event' => 'rescan_hit',
                                'payload' => [
                                    'categories' => $decision->categories,
                                    'risk_score' => $decision->riskScore,
                                    'reason' => $decision->reason,
                                ],
                            ]);
                        });
                    }
                }

                return true;
            }, $keyName);
        };

        $scan('post', 'content', Post::query());
        $scan('comment', 'body', Comment::query());

        if ($apply) {
            $this->info("Rescan complete: {$scanned} scanned, {$hits} flagged (--flag).");
        } else {
            $this->info("Rescan dry run: {$scanned} scanned, {$hits} hit(s). Re-run with --flag to apply.");
        }

        return self::SUCCESS;
    }
}
