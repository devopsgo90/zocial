<?php

namespace App\Policies;

use App\Models\Conversation;
use App\Models\User;

/**
 * TASK-151: DM authorization (bound to Conversation via Gate::policy).
 * 1:1 threads: only participants may view/send. "start" lives on UserPolicy.
 */
class MessagePolicy
{
    public function view(User $actor, Conversation $conversation): bool
    {
        return $conversation->members()->whereKey($actor->id)->exists();
    }

    public function send(User $actor, Conversation $conversation): bool
    {
        return $this->view($actor, $conversation);
    }
}
