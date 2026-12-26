<?php

namespace App\Http\Controllers;

use App\Http\Resources\PostResource;
use App\Models\Post;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * TASK-272 (S1): /saved — the viewer's bookmarks, newest save first.
 *
 * The pivot's created_at is the sort key, and Post::visibleTo keeps the
 * list honest: a post that was flagged, removed or made private after
 * being saved disappears from this page (and its pivot row is pruned)
 * instead of rendering a dead card.
 */
class SavedPostController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        // Ordering by the pivot needs a correlated subquery: joining would
        // make visibleTo's bare columns ambiguous (and duplicates).
        $posts = Post::query()
            ->visibleTo($user)
            ->whereHas('savers', fn ($q) => $q->where('users.id', $user->id))
            ->with(['user', 'media', 'group', 'sharedPost.user', 'savers' => fn ($q) => $q->where('users.id', $user->id)->withPivot('created_at')])
            ->orderByRaw('(select ps.created_at from post_saves ps where ps.post_id = posts.id and ps.user_id = ?) desc', [$user->id])
            ->paginate(10)
            ->withQueryString();

        $payload = json_decode(json_encode([
            'data' => PostResource::collection($posts),
            'current_page' => $posts->currentPage(),
            'last_page' => $posts->lastPage(),
            'total' => $posts->total(),
        ]), true);

        return Inertia::render('Saved/Index', [
            'title' => 'Saved posts',
            'posts' => $payload,
        ]);
    }
}
