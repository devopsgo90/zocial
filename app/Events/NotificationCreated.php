<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Bell-counter ping for the recipient only — payload is the new count,
 * never the notification content (keeps sockets cheap; the client
 * reloads the list over HTTP).
 */
class NotificationCreated implements ShouldBroadcastNow
{
    use Dispatchable, SerializesModels;

    public function __construct(public User $recipient) {}

    public static function dispatch(User $recipient): void
    {
        if (in_array(config('broadcasting.default'), ['reverb', 'pusher', 'redis', 'log'], true)) {
            event(new self($recipient));
        }
    }

    /** @return array<int, Channel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('user.'.$this->recipient->id)];
    }

    public function broadcastAs(): string
    {
        return 'notification.created';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['unread' => $this->recipient->notifications()->whereNull('read_at')->count()];
    }
}
