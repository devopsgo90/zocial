<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Current moderation verdict for one post or comment.
 *
 * There is exactly one row per content item (unique morph). The full decision
 * history — every analysis, approval, rejection and removal — is appended to
 * moderation_events and never updated in place. The row itself is a mutable
 * pointer to the latest verdict; events are the audit trail.
 */
#[Fillable([
    'moderatable_type',
    'moderatable_id',
    'status',
    'categories',
    'risk_score',
    'provider',
    'decided_by_owner',
    'decision_note',
])]
class ContentModeration extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_FLAGGED = 'flagged';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_REMOVED = 'removed';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_APPROVED,
        self::STATUS_FLAGGED,
        self::STATUS_REJECTED,
        self::STATUS_REMOVED,
    ];

    protected $table = 'content_moderations';

    protected function casts(): array
    {
        return [
            'categories' => 'array',
            'risk_score' => 'float',
            'decided_by_owner' => 'boolean',
        ];
    }

    public function moderatable(): MorphTo
    {
        return $this->morphTo();
    }

    public function events(): HasMany
    {
        return $this->hasMany(ModerationEvent::class)->latest('created_at');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    public function isDecided(): bool
    {
        return in_array($this->status, [self::STATUS_APPROVED, self::STATUS_FLAGGED, self::STATUS_REJECTED, self::STATUS_REMOVED], true);
    }
}
