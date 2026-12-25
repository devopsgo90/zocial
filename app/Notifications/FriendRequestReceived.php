<?php

namespace App\Notifications;

use App\Models\Friendship;
use App\Models\User;

class FriendRequestReceived extends ZocialNotification
{
    public string $pref = 'notify_friend_requests';

    public function actorId(): int
    {
        return $this->sender->id;
    }

    public function __construct(public User $sender, public Friendship $friendship)
    {
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return [
            'kind' => 'friend_request',
            'actor_id' => $this->sender->id,
            'actor' => $this->actorPayload($this->sender),
            'subject_type' => 'friendship',
            'subject_id' => $this->friendship->id,
            'excerpt' => 'sent you a friend request',
            'url' => route('friend-requests.index'),
        ];
    }
}
