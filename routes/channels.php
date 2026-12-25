<?php

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
|
| Zocial channel authorization. Registered authorizations here are checked
| on every socket subscribe. Never trust client-claimed membership.
|
*/

// Default Laravel user channel (kept for compatibility).
Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

// Phase 9: personal notification/message-preview stream (docs/realtime-strategy.md).
Broadcast::channel('user.{id}', function (User $user, int $id) {
    return $user->id === $id;
});

// Phase 9: one presence-style private channel per conversation; membership
// from the DB, not the client.
Broadcast::channel('conversation.{conversation}', function (User $user, Conversation $conversation) {
    return $conversation->members()->whereKey($user->id)->exists();
});
