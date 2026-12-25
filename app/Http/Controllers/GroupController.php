<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreGroupRequest;
use App\Http\Requests\UpdateGroupRequest;
use App\Http\Resources\GroupResource;
use App\Http\Resources\PostResource;
use App\Http\Resources\UserBriefResource;
use App\Models\Group;
use App\Models\Post;
use App\Models\User;
use App\Services\GroupService;
use App\Services\MediaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Phase 10 — Groups (TASK-133..140).
 */
class GroupController extends Controller
{
    public function __construct(
        private readonly GroupService $groups,
        private readonly MediaService $media,
    ) {
    }

    /** TASK-140: discovery listing — public groups, search + category filter, My Groups tab. */
    public function index(Request $request): Response
    {
        $me = $request->user();
        $q = trim((string) $request->query('q', ''));
        $category = (string) $request->query('category', '');
        $tab = in_array($request->query('tab'), ['discover', 'mine'], true) ? $request->query('tab') : 'discover';

        if ($tab === 'mine') {
            $myGroups = Group::query()
                ->whereRelation('memberships', fn ($w) => $w->where('user_id', $me->id)->where('status', 'approved'))
                ->orderBy('name')
                ->get();

            return Inertia::render('Groups/Index', [
                'tab' => 'mine',
                'q' => $q,
                'category' => $category,
                'categories' => Group::CATEGORIES,
                'groups' => $this->groupPage($myGroups, $me),
                'createCount' => Group::query()->discoverable()->count(),
            ]);
        }

        $query = Group::query()->discoverable();

        if ($category !== '' && in_array($category, Group::CATEGORIES, true)) {
            $query->where('category', $category);
        }

        if ($q !== '') {
            $this->applyTextSearch($query, $q);
        } else {
            $query->orderByDesc('members_count')->latest('id');
        }

        $page = $query->paginate(12)->withQueryString();

        return Inertia::render('Groups/Index', [
            'tab' => 'discover',
            'q' => $q,
            'category' => $category,
            'categories' => Group::CATEGORIES,
            'groups' => $this->groupPage($page, $me),
            'createCount' => Group::query()->discoverable()->count(),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', Group::class);

        return Inertia::render('Groups/Create', [
            'categories' => Group::CATEGORIES,
        ]);
    }

    public function store(StoreGroupRequest $request): RedirectResponse
    {
        $this->authorize('create', Group::class);
        $me = $request->user();
        $data = $request->validated();

        $group = Group::create([
            'name' => $data['name'],
            'slug' => Group::makeSlug($data['name']),
            'description' => $data['description'] ?? null,
            'privacy' => $data['privacy'],
            'category' => $data['category'] ?? null,
            'creator_id' => $me->id,
            'members_count' => 1,
        ]);

        if ($request->hasFile('avatar')) {
            $group->avatar_path = $this->media->storeImage($request->file('avatar'), 'groups', 400, 400);
        }
        if ($request->hasFile('cover_photo')) {
            $group->cover_photo_path = $this->media->storeImage($request->file('cover_photo'), 'groups', 1600);
        }
        $group->save();

        // TASK-134: creator is owner immediately (GRP-02)
        $group->memberships()->create([
            'user_id' => $me->id,
            'role' => Group::ROLE_OWNER,
            'status' => 'approved',
            'joined_at' => now(),
        ]);

        return redirect()->route('groups.show', $group)->with('success', 'Group created. You are the owner.');
    }

    /** TASK-135: group profile — cover, badges, join/leave, feed, members, admin links. */
    public function show(Request $request, Group $group): Response
    {
        $me = $request->user();
        $this->authorize('view', $group);

        $role = $group->roleFor($me);
        $isManager = in_array($role, [Group::ROLE_OWNER, Group::ROLE_ADMIN, Group::ROLE_MODERATOR], true);

        $posts = Post::query()
            ->where('group_id', $group->id)
            ->with(['user', 'media', 'group:id,name,slug', 'sharedPost.user'])
            ->visibleTo($me)
            ->latest('created_at')->latest('id')
            ->cursorPaginate(10)
            ->withQueryString();

        $postPayload = json_decode(json_encode([
            'data' => PostResource::collection($posts),
            'next_cursor' => $posts->nextCursor()?->encode(),
            'per_page' => $posts->perPage(),
        ]), true);

        $members = $group->members()->orderByDesc('group_members.joined_at')->limit(12)->get();
        $pending = $isManager
            ? $group->memberships()->with('user')->where('status', 'pending')->latest('created_at')->limit(20)->get()
                ->map(fn ($m) => ['membership_id' => $m->id] + (new UserBriefResource($m->user))->toArray($request))
            : [];

        return Inertia::render('Groups/Show', [
            'group' => (new GroupResource($group->load('creator')))->additional(['mine' => [$group->id => $role]])->toArray($request),
            'posts' => $postPayload,
            'members' => collect($members)->map(fn ($u) => (new UserBriefResource($u))->toArray($request))->values()->all(),
            'pendingRequests' => $pending,
            'canPost' => $role !== null,
            'isManager' => $isManager,
            'myRole' => $role,
            'hasPendingRequest' => $group->pendingRequestFor($me) !== null,
            'categories' => Group::CATEGORIES,
        ]);
    }

    public function members(Request $request, Group $group): Response
    {
        $me = $request->user();
        $this->authorize('view', $group);

        $role = $group->roleFor($me);
        $isManager = in_array($role, [Group::ROLE_OWNER, Group::ROLE_ADMIN, Group::ROLE_MODERATOR], true);

        $members = $group->members()->withPivot('role', 'joined_at')
            ->orderByRaw("case group_members.role when 'owner' then 0 when 'admin' then 1 when 'moderator' then 2 else 3 end")
            ->orderBy('group_members.joined_at')
            ->paginate(25)->withQueryString();

        $pending = $isManager
            ? $group->memberships()->with('user')->where('status', 'pending')->latest('created_at')->get()
                ->map(fn ($m) => ['membership_id' => $m->id, 'requested_at' => $m->created_at?->toIso8601String()] + (new UserBriefResource($m->user))->toArray($request))
            : [];

        return Inertia::render('Groups/Members', [
            'group' => (new GroupResource($group->load('creator')))->additional(['mine' => [$group->id => $role]])->toArray($request),
            'members' => [
                'data' => collect($members->items())->map(fn ($u) => [
                    'id' => $u->id,
                    'user' => (new UserBriefResource($u))->toArray($request),
                    'role' => $u->pivot->role,
                    'joined_at' => $u->pivot->joined_at,
                ])->all(),
                'current_page' => $members->currentPage(),
                'last_page' => $members->lastPage(),
                'total' => $members->total(),
            ],
            'pendingRequests' => $pending,
            'isManager' => $isManager,
            'myRole' => $role,
        ]);
    }

    /** TASK-136: join (public instant / private request). */
    public function join(Request $request, Group $group): JsonResponse
    {
        $me = $request->user();
        $this->authorize('join', $group);

        $status = $this->groups->joinOrDefault($group, $me);

        return response()->json(['status' => $status, 'members_count' => $group->fresh()->members_count]);
    }

    /** TASK-136: leave with confirm on the client; owner blocked by policy. */
    public function leave(Request $request, Group $group): JsonResponse
    {
        $this->authorize('leave', $group);
        $this->groups->leave($group, $request->user());

        return response()->json(['status' => 'left', 'members_count' => $group->fresh()->members_count]);
    }

    /** TASK-137: approve/decline requests and role changes (authorized per action). */
    public function updateMember(Request $request, Group $group, User $user): JsonResponse
    {
        $me = $request->user();
        $action = $request->validate(['action' => ['required', Rule::in(['approve', 'decline', 'promote_admin', 'promote_moderator', 'demote'])]])['action'];

        if (in_array($action, ['approve', 'decline'], true)) {
            $this->authorize('manage', $group);
            $membership = $group->pendingRequestFor($user);
            abort_if($membership === null, 422, 'No pending request from that user.');

            $action === 'approve'
                ? $this->groups->approve($group, $user, $me)
                : $this->groups->decline($group, $user);

            return response()->json(['status' => $action]);
        }

        $this->authorize('promote', $group);
        $target = $group->roleFor($user);
        abort_if($target === null, 422, 'Not a member.');
        abort_if($target === Group::ROLE_OWNER, 422, 'The owner role changes only via transfer.');
        // Admins cannot touch other admins; owners can.
        abort_if($me->id !== $group->creator_id && $target === Group::ROLE_ADMIN, 403);

        $role = match ($action) {
            'promote_admin' => Group::ROLE_ADMIN,
            'promote_moderator' => Group::ROLE_MODERATOR,
            default => Group::ROLE_MEMBER,
        };
        $this->groups->setRole($group, $user, $role);

        return response()->json(['status' => 'ok', 'role' => $role]);
    }

    /** TASK-137: remove member (moderator limits enforced here). */
    public function removeMember(Request $request, Group $group, User $user): JsonResponse
    {
        $this->authorize('manage', $group);

        $actorRole = $group->roleFor($request->user());
        $targetRole = $group->roleFor($user);
        abort_if($targetRole === null, 422, 'Not a member.');
        abort_if($user->id === $group->creator_id, 422, 'The owner cannot be removed.');
        if ($actorRole === Group::ROLE_MODERATOR && in_array($targetRole, [Group::ROLE_ADMIN, Group::ROLE_MODERATOR], true)) {
            abort(403, 'Moderators cannot remove admins or moderators.');
        }
        if ($actorRole === Group::ROLE_ADMIN && $targetRole === Group::ROLE_ADMIN) {
            abort(403, 'Only the owner can remove another admin.');
        }

        $this->groups->removeMember($group, $user, $request->user());

        return response()->json(['status' => 'removed', 'members_count' => $group->fresh()->members_count]);
    }

    /** GRP-03: admin invites a user straight into the group. */
    public function invite(Request $request, Group $group): JsonResponse
    {
        $this->authorize('manage', $group);

        $data = $request->validate(['username' => ['required', 'string', 'exists:users,username']]);
        $target = User::where('username', $data['username'])->where('is_active', true)->firstOrFail();
        abort_if($group->isMember($target), 422, 'Already a member.');

        $this->groups->invite($group, $target, $request->user());

        return response()->json(['status' => 'invited', 'members_count' => $group->fresh()->members_count]);
    }

    /** TASK-137: ownership transfer (owner only). */
    public function transfer(Request $request, Group $group): JsonResponse
    {
        $this->authorize('transfer', $group);

        $data = $request->validate(['user_id' => ['required', 'integer', 'exists:users,id']]);
        $target = User::findOrFail($data['user_id']);
        abort_unless($group->isMember($target), 422, 'New owner must be a member.');

        $this->groups->transferOwnership($group, $target, $request->user());

        return response()->json(['status' => 'transferred']);
    }

    /* ---------- admin/settings screens ---------- */

    public function edit(Request $request, Group $group): Response
    {
        $this->authorize('update', $group);

        return Inertia::render('Groups/Edit', [
            'group' => (new GroupResource($group->load('creator')))->additional(['mine' => [$group->id => $group->roleFor($request->user())]])->toArray($request),
            'categories' => Group::CATEGORIES,
        ]);
    }

    /** TASK-138: settings edit incl. slug regeneration on rename. */
    public function update(UpdateGroupRequest $request, Group $group): RedirectResponse
    {
        $data = $request->validated();

        if ($data['name'] !== $group->name) {
            $group->slug = Group::makeSlug($data['name']);
        }

        $group->name = $data['name'];
        $group->description = $data['description'] ?? null;
        $group->privacy = $data['privacy'];
        $group->category = $data['category'] ?? null;

        if ($request->hasFile('avatar')) {
            $this->media->delete($group->avatar_path);
            $group->avatar_path = $this->media->storeImage($request->file('avatar'), 'groups', 400, 400);
        }
        if ($request->hasFile('cover_photo')) {
            $this->media->delete($group->cover_photo_path);
            $group->cover_photo_path = $this->media->storeImage($request->file('cover_photo'), 'groups', 1600);
        }
        $group->save();

        return redirect()->route('groups.show', $group)->with('success', 'Group settings saved.');
    }

    /** Disband — owner only; posts and membership rows go with it. */
    public function destroy(Request $request, Group $group): RedirectResponse
    {
        $this->authorize('delete', $group);

        DB::transaction(function () use ($group) {
            Post::withTrashed()->where('group_id', $group->id)->get()->each->delete();
            $group->memberships()->delete();
            $group->delete();
        });

        return redirect()->route('groups.index')->with('success', 'Group deleted.');
    }

    /* ---------- helpers ---------- */

    private function groupPage(iterable $groups, User $me): array
    {
        $items = $groups instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator ? $groups->items() : $groups;
        $ids = collect($items)->pluck('id')->all();

        $mine = DB::table('group_members')->whereIn('group_id', $ids)
            ->where('user_id', $me->id)->where('status', 'approved')
            ->pluck('role', 'group_id')->all();
        $pendingIds = DB::table('group_members')->whereIn('group_id', $ids)
            ->where('user_id', $me->id)->where('status', 'pending')->pluck('group_id')->all();
        foreach ($pendingIds as $pid) {
            $mine[$pid] ??= 'pending';
        }

        $request = request();
        $data = collect($items)->map(fn ($g) => (new GroupResource($g->load('creator')))->additional(['mine' => $mine])->toArray($request))->all();

        if ($groups instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator) {
            return [
                'data' => $data,
                'current_page' => $groups->currentPage(),
                'last_page' => $groups->lastPage(),
                'total' => $groups->total(),
            ];
        }

        return ['data' => $data, 'current_page' => 1, 'last_page' => 1, 'total' => count($data)];
    }

    /** pgsql full-text when available, LIKE fallback elsewhere (TASK-140/142). */
    private function applyTextSearch($query, string $q): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $ts = "to_tsvector('english', coalesce(groups.name, '') || ' ' || coalesce(groups.description, ''))";
            $query->whereRaw("{$ts} @@ plainto_tsquery('english', ?)", [$q])
                ->orderByRaw("ts_rank({$ts}, plainto_tsquery('english', ?)) desc", [$q])
                ->orderByDesc('members_count');
        } else {
            $like = '%'.mb_strtolower($q).'%';
            $query->where(fn ($w) => $w->whereRaw('lower(name) like ?', [$like])
                ->orWhereRaw('lower(coalesce(description, \'\')) like ?', [$like]))
                ->orderByDesc('members_count');
        }
    }
}
