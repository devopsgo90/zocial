<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * Published-content gate for posts and comments.
 *
 * Every query on a model using this trait returns approved rows by default,
 * which is what makes "flagged content not reachable" true for future read
 * paths rather than for a list of endpoints someone remembered to patch.
 *
 * The author keeps a channel to their own pending/flagged/rejected/removed
 * items (so they can see a rejection or a "being reviewed" badge), but no
 * one else does. Admin code that must see every verdict opts out explicitly
 * with Model::withoutGlobalScope('moderation_published').
 */
trait ModeratedContent
{
    /** Name used by opt-out call sites (admin, counters, maintenance). */
    public const GLOBAL_SCOPE = 'moderation_published';

    protected static function bootModeratedContent(): void
    {
        static::addGlobalScope(self::GLOBAL_SCOPE, function (Builder $query) {
            $query->where(function (Builder $q) {
                $q->where('moderation_status', 'approved');

                $user = Auth::guard('web')->user();

                if ($user instanceof User) {
                    $q->orWhere('user_id', $user->getKey());
                }
            });
        });
    }
}
