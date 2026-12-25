<?php

namespace App\Notifications;

use App\Models\Comment;
use App\Models\User;

class CommentReplied extends ZocialNotification
{
    public string $pref = 'notify_comments';

    public function actorId(): int
    {
        return $this->replier->id;
    }

    public function __construct(public User $replier, public Comment $reply, public Comment $parent)
    {
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return [
            'kind' => 'comment_replied',
            'actor_id' => $this->replier->id,
            'actor' => $this->actorPayload($this->replier),
            'subject_type' => 'comment',
            'subject_id' => $this->reply->id,
            'excerpt' => 'replied to your comment',
            'url' => route('posts.show', $this->reply->post_id).'#comment-'.$this->reply->id,
        ];
    }
}
