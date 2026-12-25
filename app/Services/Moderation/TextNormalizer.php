<?php

namespace App\Services\Moderation;

/**
 * Normalization for matching. Deliberately conservative: it folds case,
 * common leetspeak, 3+ character repeats and separators, but does not strip
 * all punctuation (that would turn "class" into "ass" in the spaced form).
 * A compact form is used only for single-token terms with boundaries, so
 * "class" still does not match "ass".
 */
final class TextNormalizer
{
    public static function normalize(string $text): string
    {
        $text = mb_strtolower($text);

        // Mentions are not content; remove them before leet folding so an
        // @handle cannot inject letters into the normalized text.
        $text = preg_replace('/@\w+/u', ' ', $text) ?? $text;

        $leet = [
            '0' => 'o',
            '1' => 'i',
            '3' => 'e',
            '4' => 'a',
            '5' => 's',
            '7' => 't',
            '$' => 's',
            '!' => 'i',
            '+' => 't',
        ];
        $text = strtr($text, $leet);

        // s-e-x / seeex / seeeex style obfuscation.
        $text = preg_replace('/(.)\1{2,}/u', '$1', $text) ?? $text;

        // Everything that is not a letter, digit or space becomes a separator.
        $text = preg_replace('/[^a-z0-9\s]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text);
    }

    public static function compact(string $text): string
    {
        return preg_replace('/[^a-z0-9]+/u', '', mb_strtolower($text)) ?? '';
    }
}
