<?php

namespace App\Services;

use App\Models\Follow;
use App\Models\Post;
use App\Models\User;
use Illuminate\Contracts\Pagination\CursorPaginator;

/**
 * Chronological feed of posts from self + friends + followed users,
 * gated by visibility. The ranking extension point lives here: swap
 * orderFeed() for a scored pipeline later without touching controllers.
 */
class FeedService
{
    public function forUser(User $user, int $perPage = 10): CursorPaginator
    {
        $networkIds = $this->networkIds($user);
        $groupIds = $user->groups()->select('groups.id');

        $query = Post::query()
            ->with(['user', 'media', 'group:id,name,slug', 'sharedPost.user'])
            ->where(function ($w) use ($networkIds, $groupIds) {
                // own-network timeline posts + posts inside groups the
                // viewer belongs to (group attribution shown by PostResource)
                $w->where(fn ($a) => $a->whereNull('group_id')->whereIn('user_id', $networkIds))
                    ->orWhere(fn ($b) => $b->whereNotNull('group_id')->whereIn('group_id', $groupIds))
                    ->orWhereHas('user', fn ($u) => $u->alwaysVisible());
            })
            ->visibleTo($user);

        return $this->orderFeed($query)->cursorPaginate($perPage)->withQueryString();
    }

    /** @return array<int, int> */
    public function networkIds(User $user): array
    {
        $friendIds = $user->friendIds();

        $followingIds = Follow::query()
            ->where('follower_id', $user->id)
            ->pluck('following_id')
            ->all();

        return collect($friendIds)
            ->merge($followingIds)
            ->push($user->id)
            ->unique()
            ->values()
            ->all();
    }

    protected function orderFeed($query)
    {
        // Phase 1 ranking: pure chronology.
        return $query->latest('created_at')->latest('id');
    }
}
