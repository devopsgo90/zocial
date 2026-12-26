<?php

namespace App\Http\Controllers;

use App\Models\Post;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * TASK-271 (S1): bookmark toggle — same idempotent shape as PostLikeController
 * (single endpoint, flip state, JSON for the optimistic UI, back() fallback).
 * Gating mirrors viewing: you can only save a post you are allowed to see, so
 * a friend-only or private-group post of someone else 403s/404s the same way
 * the detail page does. Saving never notifies the author (it is silent by
 * design, unlike a like).
 */
class PostSaveController extends Controller
{
    public function store(Request $request, Post $post): JsonResponse|RedirectResponse
    {
        $this->authorize('view', $post);
        $user = $request->user();

        $saved = DB::transaction(function () use ($user, $post): bool {
            $existing = $post->savers()->where('users.id', $user->id)->first();

            if ($existing) {
                $post->savers()->detach($user->id);

                return false;
            }

            $post->savers()->attach($user->id);

            return true;
        });

        if ($request->expectsJson()) {
            return response()->json([
                'saved' => $saved,
                'savers_count' => $post->savers()->count(),
            ]);
        }

        return back();
    }
}
