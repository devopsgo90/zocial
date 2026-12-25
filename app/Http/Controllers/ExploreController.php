<?php

namespace App\Http\Controllers;

use App\Http\Resources\GroupResource;
use App\Http\Resources\PersonResource;
use App\Http\Resources\PostResource;
use App\Models\Group;
use App\Models\Post;
use App\Services\FriendService;
use App\Services\TrendingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * TASK-145: /explore — curated discovery page: trending posts, suggested
 * people, popular groups and the latest public timeline posts.
 */
class ExploreController extends Controller
{
    public function __construct(
        private readonly TrendingService $trending,
        private readonly FriendService $friends,
    ) {}

    public function __invoke(Request $request): Response
    {
        $me = $request->user();

        $trendingPosts = $this->trending->posts($me, 5);
        $recent = $this->recentPublicPosts($me, 10);
        $suggestions = array_map(fn (array $r) => $r['user'], $this->friends->suggestions($me, 6));

        $groups = Group::query()->discoverable()
            ->orderByDesc('members_count')->orderBy('name')
            ->limit(6)->get();

        $groupIds = $groups->pluck('id')->all();
        $mine = DB::table('group_members')
            ->whereIn('group_id', $groupIds)->where('user_id', $me->id)->where('status', 'approved')
            ->pluck('role', 'group_id')->all();

        return Inertia::render('Explore/Index', [
            'trendingPosts' => $this->postsPayload($trendingPosts, $request),
            'recentPosts' => $this->postsPayload($recent, $request),
            'suggestions' => array_map(fn ($u) => (new PersonResource($u))->toArray($request), $suggestions),
            'popularGroups' => array_map(fn ($g) => (new GroupResource($g->load('creator')))->additional(['mine' => $mine])->toArray($request), $groups->all()),
        ]);
    }

    private function recentPublicPosts($me, int $limit): array
    {
        return Post::query()
            ->whereNull('group_id')
            ->where('visibility', Post::VISIBILITY_PUBLIC)
            ->with(['user', 'media', 'group:id,name,slug', 'sharedPost.user'])
            ->visibleTo($me)
            ->latest('created_at')->latest('id')
            ->limit($limit)
            ->get()
            ->all();
    }

    private function postsPayload(array $posts, Request $request): array
    {
        return json_decode(json_encode(PostResource::collection($posts)->resolve($request)), true) ?? [];
    }
}
