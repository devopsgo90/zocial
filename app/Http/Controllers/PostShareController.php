<?php

namespace App\Http\Controllers;

use App\Http\Requests\SharePostRequest;
use App\Models\Post;
use App\Models\Share;
use App\Notifications\PostShared;
use App\Services\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class PostShareController extends Controller
{
    /** Repost: creates a feed post embedding the original + a shares row. */
    public function store(SharePostRequest $request, Post $post): RedirectResponse
    {
        $this->authorize('share', $post);

        $data = $request->validated();

        $user = $request->user();

        DB::transaction(function () use ($post, $user, $data): void {
            $comment = $data['comment'] ?? null;

            $share = Post::create([
                'user_id' => $user->id,
                'type' => $post->type,
                'content' => $comment,
                'visibility' => $data['visibility'],
                'shared_post_id' => $post->id,
            ]);

            Share::create([
                'user_id' => $user->id,
                'post_id' => $post->id,
                'comment' => $comment,
            ]);

            $post->increment('shares_count');

            // TASK-127: ShareNotification wiring
            Notifier::to($post->user, new PostShared($user, $share));
        });

        return back()->with('success', 'Post shared to your feed.');
    }
}
