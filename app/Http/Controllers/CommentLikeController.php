<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Like;
use App\Notifications\CommentLiked;
use App\Services\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CommentLikeController extends Controller
{
    /** TASK-115: toggle like on a comment — same polymorphic system as posts. */
    public function store(Request $request, Comment $comment): JsonResponse
    {
        $this->authorize('like', $comment);
        $user = $request->user();

        $liked = DB::transaction(function () use ($user, $comment): bool {
            $existing = Like::query()
                ->where('user_id', $user->id)
                ->where('likeable_id', $comment->id)
                ->where('likeable_type', Comment::class)
                ->first();

            if ($existing) {
                $existing->delete();
                $comment->decrement('likes_count');

                return false;
            }

            Like::create([
                'user_id' => $user->id,
                'likeable_id' => $comment->id,
                'likeable_type' => Comment::class,
            ]);
            $comment->increment('likes_count');

            return true;
        });

        if ($liked && $comment->user_id !== $user->id
            && ! CommentLiked::recentlySent($comment->user, $user, 'comment', $comment->id)) {
            Notifier::to($comment->user, new CommentLiked($user, $comment));
        }

        return response()->json([
            'liked' => $liked,
            'likes_count' => $comment->fresh()->likes_count,
        ]);
    }
}
