<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One append-only event in an item's moderation history.
 *
 * No updated_at and no update path: the table is a log, not a state store.
 * `event` is one of submitted|auto_safe|auto_flagged|error|approved|rejected|
 * removed|rescan_hit (see the plan's event vocabulary).
 */
#[Fillable(['content_moderation_id', 'event', 'payload'])]
class ModerationEvent extends Model
{
    public const EVENT_SUBMITTED = 'submitted';

    public const EVENT_AUTO_SAFE = 'auto_safe';

    public const EVENT_AUTO_FLAGGED = 'auto_flagged';

    public const EVENT_ERROR = 'error';

    public const EVENT_APPROVED = 'approved';

    public const EVENT_REJECTED = 'rejected';

    public const EVENT_REMOVED = 'removed';

    public const EVENT_RESCAN_HIT = 'rescan_hit';

    protected $table = 'moderation_events';

    const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function moderation(): BelongsTo
    {
        return $this->belongsTo(ContentModeration::class, 'content_moderation_id');
    }
}
