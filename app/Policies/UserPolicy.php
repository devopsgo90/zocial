<?php

namespace App\Policies;

use App\Models\User;
use App\Services\FriendService;

/**
 * TASK-151: authorization for actions whose target is another user
 * (DM start, unfriend). Follow toggles keep their controller guards.
 */
class UserPolicy
{
    public function __construct(private readonly FriendService $friends)
    {
    }

    /** DM thread may be opened: active target, not self, no block either way. */
    public function start(User $actor, User $target): bool
    {
        if ($actor->id === $target->id || ! $target->is_active) {
            return false;
        }

        return ! $this->friends->blockedEitherWay($actor, $target);
    }

    /** Unfriending requires an actual accepted friendship. */
    public function unfriend(User $actor, User $target): bool
    {
        return $actor->id !== $target->id && $actor->isFriendsWith($target);
    }
}
