<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A user card for social lists (friends, connections, search, suggestions).
 *
 * Per-user relationship context is passed once for a whole collection via
 * ->additional(['state_map' => [userId => [...]]]) with keys:
 * friend, pending_sent, pending_received, is_following, friendship_id, mutual_count.
 */
class PersonResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var User $u */
        $u = $this->resource;
        $state = $this->additional['state_map'][$u->id] ?? [];

        $friendStatus = match (true) {
            (bool) ($state['friend'] ?? false) => 'friends',
            (bool) ($state['pending_received'] ?? false) => 'pending_received',
            (bool) ($state['pending_sent'] ?? false) => 'pending_sent',
            default => 'none',
        };

        return [
            'id' => $u->id,
            'name' => $u->name,
            'username' => $u->username,
            'bio' => $u->bio,
            'avatar_url' => $u->avatar_path ? route('media.show', $u->avatar_path) : null,
            'friend_status' => $friendStatus,
            'friendship_id' => $state['friendship_id'] ?? null,
            'is_following' => (bool) ($state['is_following'] ?? false),
            'mutual_count' => (int) ($state['mutual_count'] ?? 0),
            'followers_count' => (int) ($state['followers_count'] ?? $u->followers()->count()),
            'online' => $u->is_online,
            'is_self' => $request->user()?->id === $u->id,
        ];
    }
}
