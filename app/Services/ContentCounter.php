<?php

namespace App\Services;

use App\Models\Comment;
use App\Models\Post;

/**
 * Keeps denormalized counters equal to what readers can actually see.
 *
 * Comments are counted only once they are approved, and the number is
 * recomputed rather than incremented so a pending comment can never inflate
 * it and an approval/rejection can never drift it. Recompute is one indexed
 * count per moderation event; content is a few thousand rows per post.
 */
class ContentCounter
{
    public function recalculateComments(Post $post): void
    {
        $approved = Comment::withoutGlobalScope(Comment::GLOBAL_SCOPE)
            ->where('post_id', $post->getKey())
            ->where('moderation_status', Comment::MODERATION_APPROVED)
            ->count();

        if ((int) $post->comments_count !== $approved) {
            $post->forceFill(['comments_count' => $approved])->save();
        }
    }
}
