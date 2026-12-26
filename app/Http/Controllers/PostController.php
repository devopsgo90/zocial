<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePostRequest;
use App\Http\Requests\UpdatePostRequest;
use App\Http\Resources\CommentResource;
use App\Http\Resources\PostResource;
use App\Models\Post;
use App\Services\FeedService;
use App\Services\AdminRuntimeSettings;
use App\Services\ModerationService;
use App\Services\PostService;
use App\Services\StatsCache;
use App\Services\TrendingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PostController extends Controller
{
    public function __construct(
        private readonly PostService $posts,
        private readonly FeedService $feed,
        private readonly TrendingService $trending,
        private readonly \App\Services\RecentViewService $recent,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $posts = $this->feed->forUser($user);

        // Full JSON round-trip so nested resources (shared_post) serialize to arrays.
        $payload = json_decode(json_encode([
            'data' => PostResource::collection($posts),
            'next_cursor' => $posts->nextCursor()?->encode(),
            'per_page' => $posts->perPage(),
        ]), true);

        return Inertia::render('Feed/Index', [
            'posts' => $payload,
            // TASK-245: feed ad cadence (config-driven, plan B.6).
            'adInterval' => (int) AdminRuntimeSettings::ad('feed_every_n_posts', 8),
            // TASK-143: sidebar top-5 trending widget
            'trendingPosts' => json_decode(json_encode(
                PostResource::collection($this->trending->posts($user, 5))->resolve($request)
            ), true) ?? [],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Posts/Create');
    }

    public function store(StorePostRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $user = $request->user();

        $this->posts->create([
            'user_id' => $user->id,
            'content' => $data['content'] ?? null,
            'visibility' => $data['visibility'] ?? 'public',
        ], $request->file('photos', []), $request->file('video'));

        return back()->with('success', 'Your post is live.');
    }

    public function show(Request $request, Post $post): Response
    {
        $this->authorize('view', $post);

        $me = $request->user();

        // TASK-273 (S1): record the view in the per-user recent history
        // (Redis zset, capped; silent no-op when the cache is down).
        $this->recent->record($me, $post);

        // Root comments + their replies (max 2 displayed levels), oldest first.
        $comments = $post->rootComments()
            ->with(['user', 'replies.user', 'replies.likes', 'likes', 'moderation'])
            ->orderBy('created_at')
            ->paginate(10)
            ->withQueryString();

        $payload = json_decode(json_encode([
            'data' => CommentResource::collection($comments),
            'current_page' => $comments->currentPage(),
            'last_page' => $comments->lastPage(),
            'total' => $comments->total(),
        ]), true);

        return Inertia::render('Post/Show', [
            // Round-trip like PostController@index: without it the raw
            // JsonResource serializes as a {"data":{…}} envelope and the
            // page reads post.author on undefined → blank page for viewers.
            'post' => json_decode(json_encode(
                (new PostResource($post->load(['user', 'media', 'group', 'sharedPost.user'])))->resolve($request)
            ), true),
            'comments' => $payload,
            'canComment' => $me !== null,
        ]);
    }

    public function update(UpdatePostRequest $request, Post $post): RedirectResponse
    {
        $this->authorize('update', $post);

        $data = $request->validated();

        $post->forceFill([
            'content' => $data['content'] ?? null,
            'visibility' => $data['visibility'],
            'edited_at' => now(),
        ])->save();

        // TASK-229: an edit re-submits; the post is pending until the new
        // content passes (or the owner reviews it).
        app(ModerationService::class)->resubmit($post);

        return back()->with('success', 'Post updated.');
    }

    public function destroy(Post $post): RedirectResponse
    {
        $this->authorize('delete', $post);

        $post->delete();

        StatsCache::forget($post->user_id); // TASK-155

        return back()->with('success', 'Post deleted.');
    }
}
