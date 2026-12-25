<?php

namespace App\Services\Moderation;

/**
 * Engagement/spam heuristics that need input metadata: duplicate posts and
 * mention floods. The workflow computes duplicate and mention counts before
 * calling the pipeline so the analyzer stays a pure function.
 */
final class SpamAnalyzer
{
    public function analyze(ModerationInput $input, ModerationSettings $settings): ModerationResult
    {
        $scores = [];

        if ($input->isDuplicate) {
            $scores['spam'] = max($scores['spam'] ?? 0.0, 0.95);
        }

        if ($input->mentionCount >= 10) {
            $scores['spam'] = max($scores['spam'] ?? 0.0, 0.85);
        } elseif ($input->mentionCount >= 5) {
            $scores['spam'] = max($scores['spam'] ?? 0.0, 0.6);
        }

        if ($input->linkCount >= 3) {
            $scores['spam'] = max($scores['spam'] ?? 0.0, 0.6);
        }

        return new ModerationResult($scores, 'local-spam');
    }
}
