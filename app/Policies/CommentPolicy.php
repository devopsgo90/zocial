<?php

namespace App\Policies;

use App\Models\Comment;
use App\Models\User;

class CommentPolicy
{
    public function view(User $user, Comment $comment): bool
    {
        return $comment->post->isVisibleTo($user);
    }

    public function update(User $user, Comment $comment): bool
    {
        return $user->id === $comment->user_id;
    }

    public function delete(User $user, Comment $comment): bool
    {
        // Comment author, or the post author can moderate their post.
        return $user->id === $comment->user_id || $user->id === $comment->post->user_id;
    }

    public function like(User $user, Comment $comment): bool
    {
        return $comment->post->isVisibleTo($user);
    }
}
