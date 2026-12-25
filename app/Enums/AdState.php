<?php

namespace App\Enums;

/**
 * Derived lifecycle for an advertisement. There is no stored status column:
 * scheduling is evaluated at query time so a stalled scheduler cannot miss a
 * start or end (plan B.6). Paused wins over the clock, then Scheduled, then
 * Expired, then Running.
 */
enum AdState: string
{
    case Scheduled = 'scheduled';

    case Running = 'running';

    case Expired = 'expired';

    case Paused = 'paused';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Scheduled',
            self::Running => 'Running',
            self::Expired => 'Expired',
            self::Paused => 'Paused',
        };
    }

    public function isLive(): bool
    {
        return $this === self::Running;
    }
}