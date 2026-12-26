<?php

namespace App\Notifications;

use App\Models\Comment;
use App\Models\Event;
use App\Models\Post;

/**
 * System notification for moderation outcomes (flagged/rejected/removed, or
 * approved after review). Actor is the platform, so the feed shows a neutral
 * "Zocial" label rather than a fake user.
 */
class ModerationStatus extends ZocialNotification
{
    public function __construct(
        public Post|Comment|Event $subject,
        public string $status,
        public string $message,
    ) {}

    public function actorId(): int
    {
        return 0;
    }

    public function toDatabase(object $notifiable): array
    {
        // S2: events link by slug; posts by id; comments anchor in the post.
        $url = match (true) {
            $this->subject instanceof Event => route('events.show', $this->subject->slug),
            $this->subject instanceof Post => route('posts.show', $this->subject->id),
            default => route('posts.show', $this->subject->post_id).'#comment-'.$this->subject->id,
        };

        $kind = match (true) {
            $this->subject instanceof Event => 'event',
            $this->subject instanceof Post => 'post',
            default => 'comment',
        };

        return [
            'kind' => 'moderation',
            'actor_id' => 0,
            'actor' => [
                'id' => 0,
                'name' => 'Zocial',
                'username' => null,
                'avatar_url' => null,
            ],
            'subject_type' => $kind,
            'subject_id' => $this->subject->id,
            'excerpt' => $this->message,
            'url' => $url,
        ];
    }
}
