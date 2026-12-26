<?php

namespace App\Http\Resources;

use App\Models\Post;
use App\Models\User;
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
            'author' => (new UserBriefResource($post->loadMissing('user')->user))->resolve($request),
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
            // TASK-271 (S1): bookmark state for the PostCard save button.
            'saved_by_me' => $user
                ? $post->relationLoaded('savers')
                    ? $post->savers->contains(fn ($s) => $s->id === $user->id)
                    : $post->savers()->where('users.id', $user->id)->exists()
                : false,
            'created_at' => $post->created_at?->toIso8601String(),
            'updated_at' => $post->updated_at?->toIso8601String(),
            'edited_at' => $post->edited_at?->toIso8601String(),
            'is_own' => $user && $user->id === $post->user_id,
            'moderation' => ($user && $user->id === $post->user_id)
                ? $this->moderationPayload($post)
                : null,
            'media' => PostMediumResource::collection(
                $post->loadMissing('media')->media
            )->resolve($request),
            'group' => $post->group_id ? [
                'id' => $post->group?->id,
                'name' => $post->group?->name,
                'slug' => $post->group?->slug,
            ] : null,
            'shared_post' => $post->shared_post_id
                ? $this->sharedPost($post, $user, $request)
                : null,
        ];
    }

    /**
     * A repost embeds the original, but a hidden (pending/flagged/rejected)
     * shared post must not leak through the wrapper. Return null instead of
     * throwing or rendering content the viewer may not see.
     */
    private function sharedPost(Post $post, ?User $user, Request $request): ?array
    {
        $shared = Post::withoutGlobalScope(Post::GLOBAL_SCOPE)
            ->with('user')
            ->find($post->shared_post_id);

        if ($shared === null
            || $shared->moderation_status !== Post::MODERATION_APPROVED
            || ! $shared->isVisibleTo($user)) {
            return null;
        }

        return (new self($shared))->resolve($request);
    }

    /**
     * Moderation is author-only in the payload: other viewers must not learn
     * that a post exists under a pending/flagged status. The item is hidden
     * from them anyway; the author gets the badge and the reason to act on.
     *
     * @return array<string, mixed>
     */
    private function moderationPayload(Post $post): array
    {
        $mod = $post->relationLoaded('moderation')
            ? $post->moderation
            : $post->moderation()->first();

        if ($mod === null) {
            return ['status' => $post->moderation_status, 'categories' => [], 'risk_score' => 0];
        }

        return [
            'status' => $mod->status,
            'categories' => $mod->categories ?? [],
            'risk_score' => (float) $mod->risk_score,
        ];
    }
}
