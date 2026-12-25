<?php

namespace App\Http\Resources;

use App\Models\Group;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Group card/payload for discovery grids and the group page header.
 * Pass ['mine' => [groupId => role]] via additional() for a whole collection
 * to avoid N+1 membership lookups.
 */
class GroupResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Group $g */
        $g = $this->resource;
        $mine = $this->additional['mine'] ?? [];
        $me = $request->user();

        $myRole = array_key_exists($g->id, $mine) ? $mine[$g->id] : null;
        if ($me !== null && ! array_key_exists($g->id, $mine)) {
            $myRole = $g->roleFor($me);
        }

        return [
            'id' => $g->id,
            'name' => $g->name,
            'slug' => $g->slug,
            'description' => $g->description,
            'privacy' => $g->privacy,
            'category' => $g->category,
            'members_count' => $g->members_count,
            'avatar_url' => $g->avatar_url,
            'cover_url' => $g->cover_url,
            'creator' => new UserBriefResource($g->loadMissing('creator')->creator),
            'my_role' => $myRole,
            'is_member' => $myRole !== null,
            'pending_count' => $this->when($myRole !== null && in_array($myRole, [Group::ROLE_OWNER, Group::ROLE_ADMIN, Group::ROLE_MODERATOR], true), fn () => $g->pendingMembers()->count()),
            'created_at' => $g->created_at?->toIso8601String(),
        ];
    }
}
