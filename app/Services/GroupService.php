<?php

namespace App\Services;

use App\Models\Group;
use App\Models\GroupMember;
use App\Models\User;
use App\Notifications\GroupActivity;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Phase 10 (TASK-136/137): all group membership state transitions in one
 * place — pivot row + denormalized members_count + notifications run in a
 * single transaction, and per-user suggestion caches are dropped since
 * mutual-group graphs changed.
 */
class GroupService
{
    /** Public groups join instantly; private groups create a pending request (TASK-136). */
    public function joinOrDefault(Group $group, User $user): string
    {
        if ($group->privacy === Group::PRIVACY_PRIVATE) {
            $this->requestToJoin($group, $user);

            return 'pending';
        }

        $this->join($group, $user);

        return 'joined';
    }

    public function join(Group $group, User $user): GroupMember
    {
        return DB::transaction(function () use ($group, $user) {
            $group->memberships()->where('user_id', $user->id)->delete();

            $member = GroupMember::create([
                'group_id' => $group->id,
                'user_id' => $user->id,
                'role' => Group::ROLE_MEMBER,
                'status' => 'approved',
                'joined_at' => now(),
            ]);

            $group->increment('members_count');
            $this->flushSuggestions($user);

            return $member;
        });
    }

    public function requestToJoin(Group $group, User $user): GroupMember
    {
        $member = DB::transaction(function () use ($group, $user) {
            $group->memberships()->where('user_id', $user->id)->delete();

            return GroupMember::create([
                'group_id' => $group->id,
                'user_id' => $user->id,
                'role' => Group::ROLE_MEMBER,
                'status' => 'pending',
            ]);
        });

        foreach ($this->adminsExcept($group, $user) as $admin) {
            Notifier::to($admin, new GroupActivity($user, $group, 'group_join_request', 'wants to join your group'));
        }

        return $member;
    }

    public function approve(Group $group, User $user, User $actor): void
    {
        DB::transaction(function () use ($group, $user) {
            $group->memberships()->where('user_id', $user->id)->update([
                'status' => 'approved',
                'role' => Group::ROLE_MEMBER,
                'joined_at' => now(),
            ]);
            $group->increment('members_count');
            $this->flushSuggestions($user);
        });

        Notifier::to($user, new GroupActivity($actor, $group, 'group_joined', 'your request to join was approved'));
    }

    public function decline(Group $group, User $user): void
    {
        $group->memberships()->where('user_id', $user->id)->where('status', 'pending')->delete();
    }

    /** Admin invite grants approved access straight away (GRP-03, GRP-07). */
    public function invite(Group $group, User $user, User $actor): void
    {
        $this->join($group, $user);

        Notifier::to($user, new GroupActivity($actor, $group, 'group_invited', 'invited you to the group'));
    }

    public function leave(Group $group, User $user): void
    {
        DB::transaction(function () use ($group, $user) {
            $deleted = $group->memberships()->where('user_id', $user->id)->where('status', 'approved')->delete();
            if ($deleted > 0) {
                $group->decrement('members_count');
            }
            $group->memberships()->where('user_id', $user->id)->delete();
            $this->flushSuggestions($user);
        });
    }

    public function removeMember(Group $group, User $user, User $actor): void
    {
        if ($user->id === $group->creator_id) {
            abort(422, 'The group owner cannot be removed.');
        }

        DB::transaction(function () use ($group, $user) {
            $deleted = $group->memberships()->where('user_id', $user->id)->where('status', 'approved')->delete();
            if ($deleted > 0) {
                $group->decrement('members_count');
            }
            $group->memberships()->where('user_id', $user->id)->delete();
            $this->flushSuggestions($user);
        });

        Notifier::to($user, new GroupActivity($actor, $group, 'group_removed', 'removed you from the group'));
    }

    /** Promote/demote — the caller is already policy-checked (owner/admin). */
    public function setRole(Group $group, User $user, string $role): void
    {
        if ($user->id === $group->creator_id) {
            abort(422, 'The owner role can only change via ownership transfer.');
        }

        $group->memberships()->where('user_id', $user->id)->where('status', 'approved')
            ->update(['role' => $role]);
    }

    /** TASK-137: ownership transfer — old owner becomes admin (owner cannot leave otherwise). */
    public function transferOwnership(Group $group, User $newOwner, User $actor): void
    {
        DB::transaction(function () use ($group, $newOwner, $actor) {
            $group->memberships()->where('user_id', $actor->id)->update(['role' => Group::ROLE_ADMIN]);
            $group->memberships()->where('user_id', $newOwner->id)->where('status', 'approved')
                ->update(['role' => Group::ROLE_OWNER]);
            $group->forceFill(['creator_id' => $newOwner->id])->save();
        });

        Notifier::to($newOwner, new GroupActivity($actor, $group, 'group_owner', 'group ownership was transferred to you'));
    }

    /** @return array<int, User> */
    private function adminsExcept(Group $group, User $exclude): array
    {
        return $group->admins()->where('users.id', '!=', $exclude->id)->get()->all();
    }

    private function flushSuggestions(User $user): void
    {
        Cache::forget("zocial:suggest:{$user->id}");
    }
}
