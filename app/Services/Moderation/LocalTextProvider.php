<?php

namespace App\Services\Moderation;

use App\Services\Moderation\Contracts\ModerationProvider;

/**
 * Local, in-request analysis for text, links and spam patterns. Runs before
 * any media work, so safe text publishes without a queue round-trip.
 */
final class LocalTextProvider implements ModerationProvider
{
    public function __construct(
        private readonly TextAnalyzer $text,
        private readonly LinkAnalyzer $links,
        private readonly SpamAnalyzer $spam,
    ) {}

    public function name(): string
    {
        return 'local-text';
    }

    public function supports(ModerationInput $input): bool
    {
        return trim($input->text) !== ''
            || $input->linkCount > 0
            || $input->mentionCount > 0
            || $input->isDuplicate;
    }

    public function analyze(ModerationInput $input, ModerationSettings $settings): ModerationResult
    {
        $scores = [];

        foreach ($this->text->analyze($input, $settings)->scores as $category => $score) {
            $scores[$category] = max($scores[$category] ?? 0.0, $score);
        }
        foreach ($this->links->analyze($input, $settings)->scores as $category => $score) {
            $scores[$category] = max($scores[$category] ?? 0.0, $score);
        }
        foreach ($this->spam->analyze($input, $settings)->scores as $category => $score) {
            $scores[$category] = max($scores[$category] ?? 0.0, $score);
        }

        return new ModerationResult($scores, $this->name());
    }
}
