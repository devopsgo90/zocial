<?php

namespace App\Models;

use App\Models\Concerns\ModeratedContent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * S2 (TASK-276): an event. Visibility + moderation follow the Post rules so
 * the whole existing machinery (ModeratedContent scope, moderation pipeline,
 * admin center, reports) applies: group events inherit group privacy,
 * non-group events use public/friends/private.
 */
class Event extends Model
{
    use ModeratedContent, SoftDeletes;

    public const VISIBILITY_PUBLIC = 'public';

    public const VISIBILITY_FRIENDS = 'friends';

    public const VISIBILITY_PRIVATE = 'private';

    public const RSVP_GOING = 'going';

    public const RSVP_INTERESTED = 'interested';

    public const MODERATION_PENDING = 'pending';

    public const MODERATION_APPROVED = 'approved';

    public const MODERATION_FLAGGED = 'flagged';

    public const MODERATION_REJECTED = 'rejected';

    public const MODERATION_REMOVED = 'removed';

    protected $fillable = ['title', 'description', 'location', 'starts_at', 'ends_at', 'visibility', 'group_id'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Event $event): void {
            if (empty($event->slug)) {
                $event->slug = static::uniqueSlug($event->title);
            }
        });
    }

    public static function uniqueSlug(string $title): string
    {
        $base = Str::slug(Str::limit($title, 60, '')) ?: 'event';
        $slug = $base;

        // Unscoped: the ModeratedContent global scope hides non-approved rows
        // and would blind this check to existing (e.g. rejected) slugs.
        while (static::withoutGlobalScopes()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.Str::lower(Str::random(5));
        }

        return $slug;
    }

    /**
     * Named user() (not creator()) so the shared machinery — the
     * ModeratedContent author exception, ModerationService::notifyAuthor and
     * the ModerationStatus notification — works unchanged. Same convention
     * as Post and Comment.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function attendees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'event_attendees')->withPivot('response')->withTimestamps();
    }

    public function moderation(): MorphOne
    {
        return $this->morphOne(ContentModeration::class, 'moderatable');
    }

    /** The text the moderation pipeline analyses. */
    public function moderatedText(): string
    {
        return trim($this->title."\n".(string) $this->description."\n".(string) $this->location);
    }

    /** Single visibility gate — every read path must use this (Post-parity). */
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
                    ->orWhere(function (Builder $gq) {
                        $gq->whereNotNull('group_id')
                            ->whereIn('group_id', Group::query()->select('id')->where('privacy', Group::PRIVACY_PUBLIC));
                    })
                    ->orWhere(function (Builder $gq) use ($user) {
                        $gq->whereNotNull('group_id')
                            ->whereIn('group_id', $user->groups()->select('groups.id'));
                    });
            }
        });
    }

    public function isVisibleTo(?User $user): bool
    {
        if ($this->group_id !== null) {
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

    /** Ends_at falls back to starts_at + 2 h when unset. */
    public function effectiveEnd(): Carbon
    {
        return $this->ends_at ?? $this->starts_at->copy()->addHours(2);
    }

    public function isOngoing(): bool
    {
        return $this->starts_at <= now() && $this->effectiveEnd() >= now();
    }

    public function dayKey(): string
    {
        return $this->starts_at->toDateString();
    }

    /** Routes bind by slug (posts.show(id) style is events.show(slug)). */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
