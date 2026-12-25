<?php

namespace App\Http\Controllers;

use App\Http\Requests\SharePostRequest;
use App\Models\Post;
use App\Models\Share;
use App\Notifications\PostShared;
use App\Services\ModerationService;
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

        $share = null;

        DB::transaction(function () use ($post, $user, $data, &$share): void {
            $comment = $data['comment'] ?? null;

            $share = Post::create([
                'user_id' => $user->id,
                'type' => $post->type,
                'content' => $comment,
                'visibility' => $data['visibility'],
                'shared_post_id' => $post->id,
            ]);

            // TASK-229: a repost is content too and starts pending.
            $share->forceFill(['moderation_status' => Post::MODERATION_PENDING])->save();

            Share::create([
                'user_id' => $user->id,
                'post_id' => $post->id,
                'comment' => $comment,
            ]);

            $post->increment('shares_count');

            // TASK-127: ShareNotification wiring
            Notifier::to($post->user, new PostShared($user, $share));
        });

        if ($share !== null) {
            app(ModerationService::class)->submit($share);
        }

        return back()->with('success', 'Post shared to your feed.');
    }
}
