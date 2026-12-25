<?php

namespace App\Notifications;

use App\Models\Comment;
use App\Models\User;

class CommentLiked extends ZocialNotification
{
    public string $pref = 'notify_likes';

    public function actorId(): int
    {
        return $this->liker->id;
    }

    public function __construct(public User $liker, public Comment $comment)
    {
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return [
            'kind' => 'comment_liked',
            'actor_id' => $this->liker->id,
            'actor' => $this->actorPayload($this->liker),
            'subject_type' => 'comment',
            'subject_id' => $this->comment->id,
            'excerpt' => 'liked your comment',
            'url' => route('posts.show', $this->comment->post_id).'#comment-'.$this->comment->id,
        ];
    }
}
