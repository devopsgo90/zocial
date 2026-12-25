<?php

namespace App\Policies;

use App\Models\Group;
use App\Models\User;

/**
 * TASK-133/136/137: group authorization.
 * - view: public groups open, private groups for approved members only (GRP-07)
 * - update: owner/admin; disband: owner only
 * - manage (remove/approve/invite): owner/admin/moderator
 * - promote/demote + transfer: owner/admin; transfer + disband: owner
 */
class GroupPolicy
{
    public function view(User $user, Group $group): bool
    {
        return $group->privacy === Group::PRIVACY_PUBLIC || $group->isMember($user);
    }

    public function create(User $user): bool
    {
        return $user->is_active;
    }

    public function update(User $user, Group $group): bool
    {
        return $group->isAdmin($user);
    }

    /** Disband — owner only (their group). */
    public function delete(User $user, Group $group): bool
    {
        return $group->creator_id === $user->id;
    }

    /** Join / request to join — anyone who is not already in. */
    public function join(User $user, Group $group): bool
    {
        return ! $group->isMember($user) && $group->pendingRequestFor($user) === null;
    }

    public function leave(User $user, Group $group): bool
    {
        // Owner cannot leave without transferring ownership first (TASK-136).
        return $group->isMember($user) && $group->creator_id !== $user->id;
    }

    /** Member management: remove, approve/decline, invite. */
    public function manage(User $user, Group $group): bool
    {
        if ($group->privacy !== Group::PRIVACY_PUBLIC && ! $group->isMember($user)) {
            return false;
        }

        return in_array($group->roleFor($user), [Group::ROLE_OWNER, Group::ROLE_ADMIN, Group::ROLE_MODERATOR], true);
    }

    /** Promote/demote roles — owner/admin only. */
    public function promote(User $user, Group $group): bool
    {
        return $group->isAdmin($user);
    }

    public function transfer(User $user, Group $group): bool
    {
        return $group->creator_id === $user->id;
    }

    public function post(User $user, Group $group): bool
    {
        return $group->isMember($user);
    }
}
