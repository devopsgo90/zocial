<?php

namespace App\Http\Resources;

use App\Models\Comment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CommentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Comment $c */
        $c = $this->resource;
        $user = $request->user();

        $likedByMe = $user
            ? $c->relationLoaded('likes')
                ? $c->likes->contains(fn ($l) => $l->user_id === $user->id)
                : $c->likes()->where('user_id', $user->id)->exists()
            : false;

        $replies = $c->relationLoaded('replies') ? $c->replies : collect();

        return [
            'id' => $c->id,
            'post_id' => $c->post_id,
            'author' => new UserBriefResource($c->loadMissing('user')->user),
            'parent_id' => $c->parent_id,
            'content' => $c->body,
            'likes_count' => $c->likes_count,
            'liked_by_me' => $likedByMe,
            'is_own' => (bool) ($user && $user->id === $c->user_id),
            'moderation' => ($user && $user->id === $c->user_id)
                ? [
                    'status' => $c->relationLoaded('moderation') && $c->moderation !== null
                        ? $c->moderation->status
                        : $c->moderation_status,
                    'categories' => $c->relationLoaded('moderation') && $c->moderation !== null
                        ? ($c->moderation->categories ?? [])
                        : [],
                    'risk_score' => $c->relationLoaded('moderation') && $c->moderation !== null
                        ? (float) $c->moderation->risk_score
                        : 0.0,
                ]
                : null,
            'created_at' => $c->created_at?->toIso8601String(),
            'edited_at' => $c->edited_at?->toIso8601String(),
            'replies' => self::collection($replies),
        ];
    }
}
