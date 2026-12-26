<?php

namespace App\Models;

use App\Models\Concerns\ModeratedContent;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['user_id', 'group_id', 'type', 'content', 'visibility', 'edited_at', 'shared_post_id'])]
class Post extends Model
{
    use HasFactory, ModeratedContent, SoftDeletes;

    public const MODERATION_PENDING = 'pending';

    public const MODERATION_APPROVED = 'approved';

    public const MODERATION_FLAGGED = 'flagged';

    public const MODERATION_REJECTED = 'rejected';

    public const MODERATION_REMOVED = 'removed';

    public const VISIBILITY_PUBLIC = 'public';

    public const VISIBILITY_FRIENDS = 'friends';

    public const VISIBILITY_PRIVATE = 'private';

    protected function casts(): array
    {
        return [
            'edited_at' => 'datetime',
            'likes_count' => 'integer',
            'comments_count' => 'integer',
            'shares_count' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function sharedPost(): BelongsTo
    {
        return $this->belongsTo(Post::class, 'shared_post_id');
    }

    public function media(): HasMany
    {
        return $this->hasMany(PostMedium::class)->orderBy('sort_order');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function rootComments(): HasMany
    {
        return $this->hasMany(Comment::class)->whereNull('parent_id');
    }

    public function likes(): MorphMany
    {
        return $this->morphMany(Like::class, 'likeable');
    }

    public function shares(): HasMany
    {
        return $this->hasMany(Share::class);
    }

    /** TASK-271 (S1): bookmarks. Pivot post_saves carries the saved-at stamp. */
    public function savers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'post_saves')->withPivot('created_at')->withTimestamps();
    }

    public function moderation(): MorphOne
    {
        return $this->morphOne(ContentModeration::class, 'moderatable');
    }

    /** Single visibility gate — every read path must use this. */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        return $query->where(function (Builder $q) use ($user) {
            $q->where(function (Builder $sq) {
                $sq->whereNull('group_id')->where('visibility', self::VISIBILITY_PUBLIC);
            });

            if ($user) {
                $q->orWhere(fn (Builder $own) => $own->whereNull('group_id')->where('user_id', $user->id))
                    ->orWhere(function (Builder $fq) use ($user) {
                        $fq->whereNull('group_id')
                            ->where('visibility', self::VISIBILITY_FRIENDS)
                            ->whereIn('user_id', $user->friendIds());
                    })
                    // TASK-139: group posts — public groups readable by all,
                    // private groups only by approved members.
                    ->orWhere(function (Builder $gq) {
                        $gq->whereNotNull('group_id')
                            ->whereIn('group_id', Group::query()->select('id')->where('privacy', Group::PRIVACY_PUBLIC));
                    })
                    ->orWhere(function (Builder $gq) use ($user) {
                        $gq->whereNotNull('group_id')
                            ->whereIn('group_id', $user->groups()->select('groups.id'));
                    });
            }

            $q->orWhereHas('user', fn (Builder $author) => $author->alwaysVisible());
        });
    }

    public function isVisibleTo(?User $user): bool
    {
        if ($this->user?->isAlwaysVisible()) {
            return true;
        }

        if ($this->group_id !== null) {
            // Group-scoped post: public groups readable by everyone,
            // private groups require approved membership (GRP-07).
            if ($user !== null && $user->id === $this->user_id) {
                return true;
            }

            $group = $this->group ?? Group::find($this->group_id);

            if ($group === null) {
                return false;
            }

            if ($group->privacy === Group::PRIVACY_PUBLIC) {
                return true;
            }

            return $user !== null && $group->isMember($user);
        }

        return match ($this->visibility) {
            self::VISIBILITY_PUBLIC => true,
            self::VISIBILITY_PRIVATE => $user && $user->id === $this->user_id,
            self::VISIBILITY_FRIENDS => $user && ($user->id === $this->user_id || $user->isFriendsWith($this->user)),
            default => false,
        };
    }
}
