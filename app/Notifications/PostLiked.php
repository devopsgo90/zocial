<?php

namespace App\Notifications;

use App\Models\Post;
use App\Models\User;

class PostLiked extends ZocialNotification
{
    public string $pref = 'notify_likes';

    public function actorId(): int
    {
        return $this->liker->id;
    }

    public function __construct(public User $liker, public Post $post)
    {
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return [
            'kind' => 'post_liked',
            'actor_id' => $this->liker->id,
            'actor' => $this->actorPayload($this->liker),
            'subject_type' => 'post',
            'subject_id' => $this->post->id,
            'excerpt' => 'liked your post',
            'url' => route('posts.show', $this->post->id),
        ];
    }
}
