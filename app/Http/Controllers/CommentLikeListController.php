<?php

namespace App\Http\Controllers;

use App\Http\Resources\PersonResource;
use App\Models\Comment;
use App\Models\Like;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CommentLikeListController extends Controller
{
    /** TASK-283 (2026-12-26): who liked this comment — opened by the heart button. */
    public function index(Request $request, Comment $comment): JsonResponse
    {
        $post = $comment->post;

        if ($post === null) {
            abort(404);
        }

        if (! $post->isVisibleTo($request->user())) {
            abort(403);
        }

        $likes = Like::query()
            ->where('likeable_type', Comment::class)
            ->where('likeable_id', $comment->id)
            ->with('user:id,name,username,avatar_path')
            ->orderBy('created_at')
            ->get();

        $likedIds = $request->user() ? $likes->contains('user_id', $request->user()->id) : false;

        return response()->json([
            'total' => $likes->count(),
            'you_liked' => $likedIds,
            'users' => $likes
                ->filter(fn (Like $l) => $l->user !== null)
                ->map(fn (Like $l) => (new PersonResource($l->user, ['friend' => false]))->resolve($request))
                ->values()
                ->all(),
        ]);
    }
}
