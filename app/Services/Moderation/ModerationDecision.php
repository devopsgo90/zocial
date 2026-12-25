<?php

namespace App\Services\Moderation;

/**
 * The outcome of applying thresholds to a ModerationResult.
 *
 * status is 'approved' or 'flagged'; everything else (rejected/removed) is an
 * owner decision, never an automated one.
 */
final class ModerationDecision
{
    /**
     * @param  array<int, string>  $categories
     */
    public function __construct(
        public readonly string $status,
        public readonly array $categories,
        public readonly float $riskScore,
        public readonly string $reason,
    ) {}

    public static function approve(float $risk, string $reason = 'No category reached its threshold'): self
    {
        return new self('approved', [], $risk, $reason);
    }

    /**
     * @param  array<int, string>  $categories
     */
    public static function flag(array $categories, float $risk, string $reason): self
    {
        return new self('flagged', array_values(array_unique($categories)), $risk, $reason);
    }
}
