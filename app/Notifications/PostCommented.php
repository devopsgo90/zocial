<?php

namespace App\Notifications;

use App\Models\Comment;
use App\Models\User;

class PostCommented extends ZocialNotification
{
    public string $pref = 'notify_comments';

    public function actorId(): int
    {
        return $this->commenter->id;
    }

    public function __construct(public User $commenter, public Comment $comment)
    {
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return [
            'kind' => 'post_commented',
            'actor_id' => $this->commenter->id,
            'actor' => $this->actorPayload($this->commenter),
            'subject_type' => 'comment',
            'subject_id' => $this->comment->id,
            'excerpt' => 'commented on your post',
            'url' => route('posts.show', $this->comment->post_id).'#comment-'.$this->comment->id,
        ];
    }
}
