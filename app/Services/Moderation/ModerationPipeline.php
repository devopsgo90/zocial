<?php

namespace App\Services\Moderation;

use App\Services\Moderation\Contracts\ModerationProvider;
use Illuminate\Support\Str;
use Throwable;

final class ModerationPipeline
{
    /** @var list<ModerationProvider> */
    private readonly array $providers;

    /**
     * @param  iterable<ModerationProvider>  $providers
     */
    public function __construct(iterable $providers)
    {
        $this->providers = is_array($providers) ? array_values($providers) : iterator_to_array($providers);
    }

    public function analyze(ModerationInput $input, ModerationSettings $settings): ModerationResult
    {
        $scores = [];
        $used = [];

        foreach ($this->providers as $provider) {
            if (! $provider->supports($input)) {
                continue;
            }

            try {
                $result = $provider->analyze($input, $settings);
            } catch (Throwable $e) {
                // Fail closed: one broken provider must never yield an
                // approval. The decision layer flags moderation_error.
                return new ModerationResult([], $provider->name(), true, Str::limit($e->getMessage(), 300));
            }

            $used[] = $provider->name();

            foreach ($result->scores as $category => $score) {
                $scores[$category] = max($scores[$category] ?? 0.0, (float) $score);
            }
        }

        return new ModerationResult(
            scores: $scores,
            provider: $used === [] ? 'none' : implode('+', $used),
        );
    }

    public function decide(ModerationResult $result, ModerationSettings $settings, ModerationInput $input): ModerationDecision
    {
        if ($result->failed) {
            return ModerationDecision::flag(
                [Category::ModerationError->value],
                1.0,
                'Moderation provider failed: '.$result->error,
            );
        }

        if ($settings->holdAllMedia && $input->hasMedia()) {
            return ModerationDecision::flag(
                [Category::ManualReview->value],
                1.0,
                'All media is held for owner review',
            );
        }

        $categories = [];
        $risk = 0.0;

        foreach ($result->scores as $category => $score) {
            $score = (float) $score;
            $risk = max($risk, $score);

            // Synthesis categories carry no threshold: they mean "cannot
            // decide" and must always reach a human.
            if ($category === Category::ManualReview->value || $category === Category::ModerationError->value) {
                $categories[] = $category;

                continue;
            }

            if (! in_array($category, $settings->enabledCategories, true)) {
                continue;
            }

            $threshold = $settings->thresholds[$category] ?? null;
            if ($threshold !== null && $score >= $threshold) {
                $categories[] = $category;
            }
        }

        if ($categories !== []) {
            return ModerationDecision::flag(
                $categories,
                min(1.0, max($risk, 0.99)),
                'Threshold exceeded: '.implode(', ', $categories),
            );
        }

        return ModerationDecision::approve($risk);
    }
}
