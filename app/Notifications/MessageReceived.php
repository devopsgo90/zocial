<?php

namespace App\Notifications;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;

class MessageReceived extends ZocialNotification
{
    public string $pref = 'notify_messages';

    public function __construct(public User $sender, public Message $message, public Conversation $conversation)
    {
    }

    public function actorId(): int
    {
        return $this->sender->id;
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return [
            'kind' => 'message_received',
            'actor_id' => $this->sender->id,
            'actor' => $this->actorPayload($this->sender),
            'subject_type' => 'conversation',
            'subject_id' => $this->conversation->id,
            'excerpt' => str($this->message->body)->limit(60)->toString(),
            'url' => route('messages.show', $this->conversation->id),
        ];
    }
}
