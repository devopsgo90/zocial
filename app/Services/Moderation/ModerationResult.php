<?php

namespace App\Services\Moderation;

/**
 * Per-category scores in [0, 1] plus provenance. An empty score map means
 * "nothing detected". failed=true means the provider could not run; the
 * decision layer must treat that as flagged, never approved.
 */
final class ModerationResult
{
    /**
     * @param  array<string, float>  $scores
     */
    public function __construct(
        public readonly array $scores,
        public readonly string $provider,
        public readonly bool $failed = false,
        public readonly string $error = '',
    ) {}

    public function score(string $category): float
    {
        return (float) ($this->scores[$category] ?? 0.0);
    }

    public function maxScore(): float
    {
        return $this->scores === [] ? 0.0 : max($this->scores);
    }

    public function failedCategory(): string
    {
        return Category::ModerationError->value;
    }
}
