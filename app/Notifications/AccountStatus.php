<?php

namespace App\Notifications;

use App\Models\User;

/**
 * TASK-251: account-status notice for owner suspensions and reactivations.
 * Actor is the platform (id 0), like ModerationStatus; the target page is
 * the user's own profile — for a suspended account the profile route still
 * renders (self-view) and communicates the state.
 */
class AccountStatus extends ZocialNotification
{
    public function __construct(
        public User $subject,
        public string $status,
        public string $message,
    ) {}

    public function actorId(): int
    {
        return 0;
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'kind' => 'account',
            'actor_id' => 0,
            'actor' => [
                'id' => 0,
                'name' => 'Zocial',
                'username' => null,
                'avatar_url' => null,
            ],
            'subject_type' => 'user',
            'subject_id' => $this->subject->id,
            'status' => $this->status,
            'excerpt' => $this->message,
            'url' => route('profile.show', $this->subject),
        ];
    }
}
