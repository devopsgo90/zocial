<?php

namespace App\Notifications;

use App\Models\Friendship;
use App\Models\User;

class FriendRequestAccepted extends ZocialNotification
{
    public string $pref = 'notify_friend_requests';

    public function actorId(): int
    {
        return $this->acceptor->id;
    }

    public function __construct(public User $acceptor, public Friendship $friendship)
    {
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return [
            'kind' => 'friend_accepted',
            'actor_id' => $this->acceptor->id,
            'actor' => $this->actorPayload($this->acceptor),
            'subject_type' => 'friendship',
            'subject_id' => $this->friendship->id,
            'excerpt' => 'accepted your friend request',
            'url' => route('profile.show', $this->acceptor->username),
        ];
    }
}
