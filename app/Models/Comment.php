<?php

namespace App\Models;

use App\Models\Concerns\ModeratedContent;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['post_id', 'user_id', 'parent_id', 'body', 'edited_at'])]
class Comment extends Model
{
    use HasFactory, ModeratedContent, SoftDeletes;

    public const MODERATION_PENDING = 'pending';

    public const MODERATION_APPROVED = 'approved';

    public const MODERATION_FLAGGED = 'flagged';

    public const MODERATION_REJECTED = 'rejected';

    public const MODERATION_REMOVED = 'removed';

    protected function casts(): array
    {
        return ['edited_at' => 'datetime', 'likes_count' => 'integer'];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->latest('created_at');
    }

    public function likes(): MorphMany
    {
        return $this->morphMany(Like::class, 'likeable');
    }

    public function moderation(): MorphOne
    {
        return $this->morphOne(ContentModeration::class, 'moderatable');
    }
}
