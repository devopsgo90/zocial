<?php

namespace App\Notifications;

use App\Models\Group;
use App\Models\User;

/**
 * Group activity ping (member added, post in joined group, etc.).
 * The generic payload lets Phase 10 reuse it for all group events.
 */
class GroupActivity extends ZocialNotification
{
    public function __construct(
        public User $actor,
        public Group $group,
        public string $kind = 'group_activity',
        public string $excerpt = 'group activity',
    ) {
    }

    public function actorId(): int
    {
        return $this->actor->id;
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return [
            'kind' => $this->kind,
            'actor_id' => $this->actor->id,
            'actor' => $this->actorPayload($this->actor),
            'subject_type' => 'group',
            'subject_id' => $this->group->id,
            'excerpt' => $this->excerpt,
            'url' => '/g/'.$this->group->slug, // route groups.show lands in Phase 10
        ];
    }
}
