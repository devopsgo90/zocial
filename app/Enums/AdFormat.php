<?php

namespace App\Enums;

enum AdFormat: string
{
    case Banner = 'banner';

    case Video = 'video';

    public function label(): string
    {
        return match ($this) {
            self::Banner => 'Banner',
            self::Video => 'Video',
        };
    }
}