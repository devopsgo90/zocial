<?php

namespace App\Http\Controllers;

use App\Http\Resources\PersonResource;
use App\Models\Like;
use App\Models\Post;
use App\Notifications\PostLiked;
use App\Services\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PostLikeController extends Controller
{
    /** TASK-283 (2026-12-26): who liked this post — opened by the heart button. */
    public function index(Request $request, Post $post): JsonResponse
    {
        if (! $post->isVisibleTo($request->user())) {
            abort(403);
        }

        $likes = Like::query()
            ->where('likeable_type', Post::class)
            ->where('likeable_id', $post->id)
            ->with('user:id,name,username,avatar_path')
            ->orderBy('created_at')
            ->get();

        return response()->json([
            'total' => $likes->count(),
            'you_liked' => $request->user() ? $likes->contains('user_id', $request->user()->id) : false,
            'users' => $likes
                ->filter(fn (Like $l) => $l->user !== null)
                ->map(fn (Like $l) => (new PersonResource($l->user, ['friend' => false]))->resolve($request))
                ->values()
                ->all(),
        ]);
    }

    /** Toggle — idempotent single endpoint. */
    public function store(Request $request, Post $post): JsonResponse|RedirectResponse
    {
        $this->authorize('like', $post);
        $user = $request->user();

        $liked = DB::transaction(function () use ($user, $post): bool {
            $existing = Like::query()
                ->where('user_id', $user->id)
                ->where('likeable_id', $post->id)
                ->where('likeable_type', Post::class)
                ->first();

            if ($existing) {
                $existing->delete();
                $post->decrement('likes_count');

                return false;
            }

            Like::create([
                'user_id' => $user->id,
                'likeable_id' => $post->id,
                'likeable_type' => Post::class,
            ]);
            $post->increment('likes_count');

            return true;
        });

        // TASK-114: notify the author, debounced — unlike/re-like inside the
        // window must not stack unread notifications.
        if ($liked && $post->user_id !== $user->id
            && ! PostLiked::recentlySent($post->user, $user, 'post', $post->id)) {
            Notifier::to($post->user, new PostLiked($user, $post));
        }

        if ($request->expectsJson()) {
            return response()->json([
                'liked' => $liked,
                'likes_count' => $post->fresh()->likes_count,
            ]);
        }

        return back();
    }
}
