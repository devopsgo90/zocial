<?php

namespace App\Services\Moderation;

final class TextAnalyzer
{
    public function analyze(ModerationInput $input, ModerationSettings $settings): ModerationResult
    {
        $normalized = TextNormalizer::normalize($input->text);
        $compact = TextNormalizer::compact($input->text);

        if ($normalized === '' && $compact === '') {
            return new ModerationResult([], 'local-text');
        }

        $scores = [];

        foreach (Lexicon::terms() as $category => $terms) {
            $hits = 0;
            foreach ($terms as $term) {
                if ($this->matchesTerm($term, $normalized, $compact)) {
                    $hits++;
                }
            }

            if ($hits > 0) {
                // One term: strong signal. Two or more distinct terms: near-certain.
                $scores[$category] = max($scores[$category] ?? 0.0, $hits >= 2 ? 1.0 : 0.85);
            }
        }

        $customHits = 0;
        foreach ($settings->customTerms as $term) {
            if ($this->matchesTerm($term, $normalized, $compact)) {
                $customHits++;
            }
        }

        if ($customHits > 0) {
            $scores['custom'] = max($scores['custom'] ?? 0.0, $customHits >= 2 ? 1.0 : 0.9);
        }

        return new ModerationResult($scores, 'local-text');
    }

    private function matchesTerm(string $term, string $normalized, string $compact): bool
    {
        $term = TextNormalizer::normalize($term);

        if ($term === '') {
            return false;
        }

        if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote($term, '/').'(?![\p{L}\p{N}])/u', $normalized) === 1) {
            return true;
        }

        // Single-token obfuscation (s3x, s e x becomes s e x in spaced form, so
        // this catches concatenations with boundaries). Multi-word terms rely
        // on the spaced form to avoid merging unrelated words.
        if (! str_contains($term, ' ')) {
            $pattern = '/(?<![a-z0-9])'.preg_quote($term, '/').'(?![a-z0-9])/';

            return preg_match($pattern, $compact) === 1;
        }

        return false;
    }
}
