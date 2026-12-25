<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCommentRequest;
use App\Http\Requests\UpdateCommentRequest;
use App\Models\Comment;
use App\Models\Post;
use App\Notifications\CommentReplied;
use App\Notifications\PostCommented;
use App\Services\ContentCounter;
use App\Services\ModerationService;
use App\Services\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class CommentController extends Controller
{
    /** TASK-116: create a comment (or reply when parent_id given). */
    public function store(StoreCommentRequest $request, Post $post): RedirectResponse
    {
        $this->authorize('view', $post);
        abort_unless($post->group_id === null, 422); // group posts land in Phase 10

        $me = $request->user();
        $data = $request->validated();

        // Flatten nesting to max 2 levels: a reply to a reply attaches to the root.
        $parent = null;
        if (! empty($data['parent_id'])) {
            $parent = Comment::query()->where('post_id', $post->id)->find($data['parent_id']);
            abort_if($parent === null, 422, 'Unknown parent comment.');
            if ($parent->parent_id !== null) {
                $parent = Comment::find($parent->parent_id);
            }
        }

        $comment = DB::transaction(function () use ($post, $me, $parent, $data) {
            $comment = Comment::create([
                'post_id' => $post->id,
                'user_id' => $me->id,
                'parent_id' => $parent?->id,
                'body' => trim($data['body']),
            ]);

            // TASK-229: comments enter pending. The counter is recalculated
            // from approved rows only, so a pending comment is never counted.
            $comment->forceFill(['moderation_status' => Comment::MODERATION_PENDING])->save();

            return $comment;
        });

        app(ModerationService::class)->submit($comment);

        if ($comment->moderation_status === Comment::MODERATION_APPROVED) {
            app(ContentCounter::class)->recalculateComments($post);

            // Notify the post author only once the comment is actually visible.
            if ($post->user_id !== $me->id) {
                Notifier::to($post->user, new PostCommented($me, $comment));
            }

            // Reply notifications also wait for publication (TASK-229).
            if ($parent && $parent->user_id !== $me->id) {
                Notifier::to($parent->user, new CommentReplied($me, $comment, $parent));
            }

            return back()->with('success', 'Comment posted.');
        }

        return back()->with('success', 'Comment submitted for review.');
    }

    /** TASK-116: edit own comment. */
    public function update(UpdateCommentRequest $request, Comment $comment): RedirectResponse
    {
        $this->authorize('update', $comment);

        $comment->forceFill(['body' => $request->validated('body'), 'edited_at' => now()])->save();

        // TASK-229: edits re-submit and can make the comment invisible to
        // everyone but its author until the new content is reviewed.
        app(ModerationService::class)->resubmit($comment);

        return back()->with('success', 'Comment updated.');
    }

    /** TASK-116: delete own comment (post author may moderate too). */
    public function destroy(Comment $comment): RedirectResponse
    {
        $this->authorize('delete', $comment);

        DB::transaction(function () use ($comment) {
            $replyIds = Comment::query()->where('parent_id', $comment->id)->pluck('id');
            $affected = $replyIds->push($comment->id);

            // Drop like rows of the removed comments and soft-delete them.
            DB::table('likes')
                ->where('likeable_type', Comment::class)
                ->whereIn('likeable_id', $affected)
                ->delete();

            Comment::query()->whereIn('id', $affected)->delete();

            Post::whereKey($comment->post_id)->decrement('comments_count', $affected->count());
        });

        return back()->with('success', 'Comment deleted.');
    }
}
