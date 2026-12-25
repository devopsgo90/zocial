<?php

namespace App\Notifications;

use App\Models\Post;
use App\Models\User;

class PostShared extends ZocialNotification
{
    public string $pref = 'notify_shares';

    public function __construct(public User $sharer, public Post $share)
    {
    }

    public function actorId(): int
    {
        return $this->sharer->id;
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        $original = $this->share->sharedPost;

        return [
            'kind' => 'post_shared',
            'actor_id' => $this->sharer->id,
            'actor' => $this->actorPayload($this->sharer),
            'subject_type' => 'post',
            'subject_id' => $original?->id ?? $this->share->id,
            'excerpt' => 'shared your post',
            'url' => route('posts.show', $this->share->id),
        ];
    }
}
