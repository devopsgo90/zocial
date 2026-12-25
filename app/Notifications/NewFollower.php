<?php

namespace App\Notifications;

use App\Models\User;

class NewFollower extends ZocialNotification
{
    public string $pref = '';

    public function actorId(): int
    {
        return $this->follower->id;
    }

    public function __construct(public User $follower)
    {
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return [
            'kind' => 'new_follower',
            'actor_id' => $this->follower->id,
            'actor' => $this->actorPayload($this->follower),
            'subject_type' => 'user',
            'subject_id' => $this->follower->id,
            'excerpt' => 'started following you',
            'url' => route('profile.show', $this->follower->username),
        ];
    }
}
