<?php

namespace App\Policies;

use App\Models\Event;
use App\Models\Group;
use App\Models\User;

/**
 * S2 (TASK-276): event access. view mirrors PostPolicy (the visibility gate
 * is the moderation + privacy answer); create requires being a member when
 * the event targets a group; update/delete follow the owner-or-group-staff
 * rule used for posts.
 */
class EventPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Event $event): bool
    {
        return $event->isVisibleTo($user);
    }

    public function create(User $user, ?Group $group = null): bool
    {
        if ($group === null) {
            return true;
        }

        return $group->isMember($user);
    }

    public function update(User $user, Event $event): bool
    {
        return $user->id === $event->user_id;
    }

    public function delete(User $user, Event $event): bool
    {
        if ($user->id === $event->user_id) {
            return true;
        }

        if ($event->group_id !== null) {
            $role = $event->group?->roleFor($user);

            return in_array($role, [Group::ROLE_OWNER, Group::ROLE_ADMIN, Group::ROLE_MODERATOR], true);
        }

        return false;
    }

    /** RSVP needs to see the event; the going/interested choice is free. */
    public function rsvp(User $user, Event $event): bool
    {
        return $event->isVisibleTo($user);
    }
}
