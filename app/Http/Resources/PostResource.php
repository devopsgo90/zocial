<?php

namespace App\Http\Resources;

use App\Models\Post;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PostResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Post $post */
        $post = $this->resource;
        $user = $request->user();

        return [
            'id' => $post->id,
            'author' => new UserBriefResource($post->loadMissing('user')->user),
            'type' => $post->type,
            'content' => $post->content,
            'visibility' => $post->visibility,
            'likes_count' => $post->likes_count,
            'comments_count' => $post->comments_count,
            'shares_count' => $post->shares_count,
            'liked_by_me' => $user
                ? $post->relationLoaded('likes')
                    ? $post->likes->contains(fn ($l) => $l->user_id === $user->id)
                    : $post->likes()->where('user_id', $user->id)->exists()
                : false,
            'created_at' => $post->created_at?->toIso8601String(),
            'updated_at' => $post->updated_at?->toIso8601String(),
            'edited_at' => $post->edited_at?->toIso8601String(),
            'is_own' => $user && $user->id === $post->user_id,
            'media' => PostMediumResource::collection(
                $post->loadMissing('media')->media
            ),
            'group' => $post->group_id ? [
                'id' => $post->group?->id,
                'name' => $post->group?->name,
                'slug' => $post->group?->slug,
            ] : null,
            'shared_post' => $post->shared_post_id
                ? new self($post->loadMissing('sharedPost.user')->sharedPost)
                : null,
        ];
    }
}
