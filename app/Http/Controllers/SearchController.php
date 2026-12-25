<?php

namespace App\Http\Controllers;

use App\Http\Resources\GroupResource;
use App\Http\Resources\PersonResource;
use App\Http\Resources\PostResource;
use App\Models\Friendship;
use App\Models\Group;
use App\Models\Post;
use App\Models\User;
use App\Services\FriendService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\AbstractPaginator;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * TASK-141/142: unified search (All / People / Posts / Groups) with
 * PostgreSQL full-text ranking. Phase 8 people search (TASK-118) is preserved
 * as the People tab; SRCH-06 suggestions live in ::suggest.
 *
 * Results are privacy-gated per user (visibleTo), so lists are deliberately
 * not cached without a per-user key (caching-strategy ADR anti-patterns).
 */
class SearchController extends Controller
{
    private const TYPES = ['all', 'people', 'posts', 'groups'];

    public function __construct(private readonly FriendService $friends)
    {
    }

    public function index(Request $request): Response
    {
        $me = $request->user();
        $q = trim((string) $request->query('q', ''));
        $type = in_array((string) $request->query('type'), self::TYPES, true) ? (string) $request->query('type') : 'all';

        $people = $q !== '' ? $this->people($request, $me, $q, $this->perPage($type)) : null;
        $posts = $q !== '' ? $this->posts($me, $q, $this->perPage($type)) : null;
        $groups = $q !== '' ? $this->groups($me, $q, $this->perPage($type)) : null;

        $section = fn (?AbstractPaginator $p) => $p === null ? null : [
            'data' => array_values(array_map(fn ($r) => $r->toArray($request), $p->items())),
            'current_page' => $p->currentPage(),
            'last_page' => $p->lastPage(),
            'total' => $p->total(),
        ];

        return Inertia::render('Search/Index', [
            'q' => $q,
            'type' => $type,
            'people' => $section($people),
            'posts' => $section($posts),
            'groups' => $section($groups),
            'pendingReceived' => Friendship::query()
                ->where('receiver_id', $me->id)->where('status', Friendship::STATUS_PENDING)->count(),
        ]);
    }

    /** SRCH-06: debounced search-as-you-type dropdown — top 5 combined. */
    public function suggest(Request $request): JsonResponse
    {
        $me = $request->user();
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['items' => []]);
        }

        $items = [];

        $users = User::query()->where('is_active', true)
            ->where(fn ($x) => $x->whereRaw('lower(name) like ?', ['%'.mb_strtolower($q).'%'])
                ->orWhereRaw('lower(username) like ?', ['%'.mb_strtolower($q).'%']))
            ->orderBy('name')->limit(3)->get();
        foreach ($users as $u) {
            $items[] = ['type' => 'person', 'label' => $u->name, 'sub' => '@'.$u->username, 'href' => '/u/'.$u->username];
        }

        $groups = Group::query()->discoverable();
        $this->applyGroupText($groups, $q);
        foreach ($groups->limit(2)->get() as $g) {
            $items[] = ['type' => 'group', 'label' => $g->name, 'sub' => $g->members_count.' members', 'href' => '/g/'.$g->slug];
        }

        return response()->json(['items' => array_slice($items, 0, 5)]);
    }

    /* ---------- tabs ---------- */

    private function perPage(string $type): int
    {
        return $type === 'all' ? 5 : 15;
    }

    private function people(Request $request, User $me, string $q, int $limit): AbstractPaginator
    {
        $query = User::query()
            ->where('is_active', true)
            ->where(fn ($x) => $x
                ->whereRaw('lower(name) like ?', ['%'.mb_strtolower($q).'%'])
                ->orWhereRaw('lower(username) like ?', ['%'.mb_strtolower($q).'%']))
            ->orderByRaw('case when lower(username) = ? then 0 else 1 end', [mb_strtolower($q)])
            ->orderByRaw('case when lower(name) = ? then 0 else 1 end', [mb_strtolower($q)])
            ->orderBy('name')
            ->paginate($limit)->withQueryString();

        $ids = $query->pluck('id')->all();
        $state = $this->friends->statusMap($me, $ids);
        $mutuals = $this->friends->mutualCounts($me, $ids);
        $followers = DB::table('followers')
            ->whereIn('following_id', $ids)
            ->groupBy('following_id')
            ->select('following_id', DB::raw('count(*) as c'))
            ->pluck('c', 'following_id');
        foreach ($ids as $id) {
            $state[$id]['mutual_count'] = $mutuals[$id] ?? 0;
            $state[$id]['followers_count'] = (int) ($followers[$id] ?? 0);
        }

        $query->setCollection(collect($query->items())->map(
            fn ($u) => (new PersonResource($u))->additional(['state_map' => $state])
        ));

        return $query;
    }

    /** TASK-142: pgsql FTS ranked post search; only privacy-visible posts returned. */
    private function posts(User $me, string $q, int $limit): AbstractPaginator
    {
        $query = Post::query()
            ->with(['user', 'media', 'group:id,name,slug', 'sharedPost.user'])
            ->visibleTo($me);

        if (DB::getDriverName() === 'pgsql') {
            $ts = "to_tsvector('english', coalesce(posts.content, ''))";
            $query->whereRaw("{$ts} @@ plainto_tsquery('english', ?)", [$q])
                ->orderByRaw("ts_rank({$ts}, plainto_tsquery('english', ?)) desc", [$q])
                ->orderByDesc('created_at');
        } else {
            $query->whereRaw('lower(content) like ?', ['%'.mb_strtolower($q).'%'])
                ->orderByDesc('created_at');
        }

        $page = $query->paginate($limit)->withQueryString();
        $page->setCollection(collect($page->items())->map(fn ($p) => new PostResource($p)));

        return $page;
    }

    /** TASK-141: groups tab — public groups only (GRP-07). */
    private function groups(User $me, string $q, int $limit): AbstractPaginator
    {
        $query = Group::query()->discoverable();
        $this->applyGroupText($query, $q);
        $page = $query->paginate($limit)->withQueryString();

        $ids = collect($page->items())->pluck('id')->all();
        $mine = DB::table('group_members')->whereIn('group_id', $ids)
            ->where('user_id', $me->id)->where('status', 'approved')
            ->pluck('role', 'group_id')->all();

        $page->setCollection(collect($page->items())->map(
            fn ($g) => (new GroupResource($g->load('creator')))->additional(['mine' => $mine])
        ));

        return $page;
    }

    private function applyGroupText($query, string $q): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $ts = "to_tsvector('english', coalesce(groups.name, '') || ' ' || coalesce(groups.description, ''))";
            $query->whereRaw("{$ts} @@ plainto_tsquery('english', ?)", [$q])
                ->orderByRaw("ts_rank({$ts}, plainto_tsquery('english', ?)) desc", [$q])
                ->orderByDesc('members_count');
        } else {
            $query->whereRaw('lower(name) like ?', ['%'.mb_strtolower($q).'%'])
                ->orderByDesc('members_count');
        }
    }
}
