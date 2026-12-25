<?php

namespace App\Policies;

use App\Models\Friendship;
use App\Models\User;

/**
 * TASK-151: friendship authorization (TASK-151 audit).
 * Registered explicitly for the Friendship model; the unfriend action takes
 * the target user because no Friendship row needs to be resolved client-side.
 */
class FriendshipPolicy
{
    /** Receiver may accept/decline a pending request. */
    public function handle(User $actor, Friendship $friendship): bool
    {
        return $friendship->status === Friendship::STATUS_PENDING
            && $friendship->receiver_id === $actor->id;
    }

    /** Sender may cancel their own pending request. */
    public function cancel(User $actor, Friendship $friendship): bool
    {
        return $friendship->status === Friendship::STATUS_PENDING
            && $friendship->sender_id === $actor->id;
    }

    /** Either side may drop the pending row (accept/decline/cancel semantics in controller). */
    public function remove(User $actor, Friendship $friendship): bool
    {
        return $friendship->status === Friendship::STATUS_PENDING
            && in_array($actor->id, [$friendship->sender_id, $friendship->receiver_id], true);
    }
}
