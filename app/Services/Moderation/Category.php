<?php

namespace App\Services\Moderation;

enum Category: string
{
    case Sexual = 'sexual';

    case Nudity = 'nudity';

    case Violence = 'violence';

    case Gambling = 'gambling';

    case Hate = 'hate';

    case Harassment = 'harassment';

    case Threats = 'threats';

    case Spam = 'spam';

    case Dangerous = 'dangerous';

    case Custom = 'custom';

    /** Held for a human because no local classifier could decide. */
    case ManualReview = 'manual_review';

    /** Provider/analysis failure — fail closed. */
    case ModerationError = 'moderation_error';

    public static function fromValue(string $value): self
    {
        return self::tryFrom($value) ?? self::Custom;
    }

    public function label(): string
    {
        return match ($this) {
            self::Sexual => 'Sexual content',
            self::Nudity => 'Nudity',
            self::Violence => 'Violence',
            self::Gambling => 'Online gambling',
            self::Hate => 'Hate speech',
            self::Harassment => 'Harassment',
            self::Threats => 'Threats',
            self::Spam => 'Spam',
            self::Dangerous => 'Dangerous/illegal',
            self::Custom => 'Custom term',
            self::ManualReview => 'Manual review',
            self::ModerationError => 'Moderation error',
        };
    }
}
