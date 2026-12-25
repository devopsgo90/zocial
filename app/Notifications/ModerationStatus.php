<?php

namespace App\Notifications;

use App\Models\Comment;
use App\Models\Post;

/**
 * System notification for moderation outcomes (flagged/rejected/removed, or
 * approved after review). Actor is the platform, so the feed shows a neutral
 * "Zocial" label rather than a fake user.
 */
class ModerationStatus extends ZocialNotification
{
    public function __construct(
        public Post|Comment $subject,
        public string $status,
        public string $message,
    ) {}

    public function actorId(): int
    {
        return 0;
    }

    public function toDatabase(object $notifiable): array
    {
        $url = $this->subject instanceof Post
            ? route('posts.show', $this->subject->id)
            : route('posts.show', $this->subject->post_id).'#comment-'.$this->subject->id;

        return [
            'kind' => 'moderation',
            'actor_id' => 0,
            'actor' => [
                'id' => 0,
                'name' => 'Zocial',
                'username' => null,
                'avatar_url' => null,
            ],
            'subject_type' => $this->subject instanceof Post ? 'post' : 'comment',
            'subject_id' => $this->subject->id,
            'excerpt' => $this->message,
            'url' => $url,
        ];
    }
}
