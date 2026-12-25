<?php

namespace App\Policies;

use App\Models\Group;
use App\Models\Post;
use App\Models\User;

class PostPolicy
{
    public function view(User $user, Post $post): bool
    {
        return $post->isVisibleTo($user);
    }

    public function update(User $user, Post $post): bool
    {
        return $user->id === $post->user_id;
    }

    public function delete(User $user, Post $post): bool
    {
        // Author, or a group admin/moderator for group posts (TASK-137).
        if ($user->id === $post->user_id) {
            return true;
        }

        if ($post->group_id !== null) {
            $role = $post->group?->roleFor($user);

            return in_array($role, [Group::ROLE_OWNER, Group::ROLE_ADMIN, Group::ROLE_MODERATOR], true);
        }

        return false;
    }

    public function like(User $user, Post $post): bool
    {
        return $post->isVisibleTo($user);
    }

    public function share(User $user, Post $post): bool
    {
        return $post->visibility === Post::VISIBILITY_PUBLIC
            || ($post->visibility === Post::VISIBILITY_FRIENDS && $user->isFriendsWith($post->user));
    }
}
