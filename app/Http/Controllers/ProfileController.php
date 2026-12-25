<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Http\Resources\PersonResource;
use App\Http\Resources\UserBriefResource;
use App\Models\Friendship;
use App\Models\Post;
use App\Models\User;
use App\Services\FriendService;
use App\Services\StatsCache;
use App\Services\MediaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function __construct(
        private readonly MediaService $media,
        private readonly FriendService $friends,
    ) {
    }

    public function show(Request $request, User $user): Response
    {
        abort_unless($user->is_active, 404);

        $viewer = $request->user();
        $isSelf = $viewer && $viewer->id === $user->id;
        $canSeePosts = $isSelf || ($viewer && $viewer->isFriendsWith($user)) || $user->profile_visibility === 'public';

        $posts = Post::query()
            ->with(['user', 'media' => fn ($q) => $q->select('id', 'post_id', 'file_path', 'file_type', 'thumbnail_path')])
            ->where('user_id', $user->id)
            ->whereNull('group_id')
            ->when(! $canSeePosts, fn ($q) => $q->where('visibility', Post::VISIBILITY_PUBLIC))
            ->when($viewer && ! $isSelf, fn ($q) => $q->where(fn ($w) => $w
                ->where('visibility', Post::VISIBILITY_PUBLIC)
                ->when($viewer->isFriendsWith($user), fn ($fw) => $fw->orWhere('visibility', Post::VISIBILITY_FRIENDS))))
            ->latest('created_at')
            ->cursorPaginate(10)
            ->withQueryString();

        $pending = $viewer && ! $isSelf ? Friendship::pendingBetween($viewer, $user) : null;

        $mutualIds = $viewer && ! $isSelf ? $this->friends->mutualFriendIds($viewer, $user) : [];
        $mutualUsers = $mutualIds !== []
            ? User::query()->whereIn('id', array_slice($mutualIds, 0, 8))->orderBy('name')->get()
            : collect();

        return Inertia::render('Profile/Show', [
            'profileUser' => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'bio' => $user->bio,
                'location' => $user->location,
                'website' => $user->website,
                'avatar_url' => $user->avatar_path ? route('media.show', $user->avatar_path) : null,
                'cover_url' => $user->cover_photo_path ? route('media.show', $user->cover_photo_path) : null,
                'joined_at' => $user->created_at?->toDateString(),
                ...StatsCache::forUser($user),
                'is_self' => (bool) $isSelf,
                'is_friend' => $viewer && ! $isSelf && $viewer->isFriendsWith($user),
                'is_following' => $viewer && ! $isSelf && $user->followers()->whereKey($viewer->id)->exists(),
                // Phase 8 social state (TASK-104/113)
                'friend_status' => match (true) {
                    (bool) ($viewer && $isSelf) => 'self',
                    (bool) ($viewer && $viewer->isFriendsWith($user)) => 'friends',
                    (bool) ($pending && $pending->sender_id === $viewer->id) => 'pending_sent',
                    (bool) $pending => 'pending_received',
                    default => 'none',
                },
                'friendship_id' => $pending?->id,
                'mutual_friends_count' => count($mutualIds),
                'mutual_friends' => $mutualUsers->map(fn (User $m) => [
                    'id' => $m->id,
                    'name' => $m->name,
                    'username' => $m->username,
                    'avatar_url' => $m->avatar_path ? route('media.show', $m->avatar_path) : null,
                ])->values(),
                'blocked_either_way' => $viewer && ! $isSelf && $this->friends->blockedEitherWay($viewer, $user),
            ],
            'posts' => $posts,
        ]);
    }

    /**
     * TASK-111: friends / followers / following lists for any profile.
     * tab: friends | followers | following
     */
    public function connections(Request $request, User $user, string $tab = 'friends'): Response
    {
        abort_unless($user->is_active, 404);
        abort_unless(in_array($tab, ['friends', 'followers', 'following'], true), 404);

        $me = $request->user();
        $q = trim((string) $request->query('q', ''));

        $idsQuery = match ($tab) {
            'friends' => $user->friendIds(),
            'followers' => $user->followers()->pluck('users.id')->all(),
            'following' => $user->following()->pluck('users.id')->all(),
        };

        $users = User::query()
            ->whereIn('id', $idsQuery)
            ->where('is_active', true)
            ->when($q !== '', function ($w) use ($q) {
                $like = '%'.mb_strtolower($q).'%';
                $w->where(fn ($x) => $x->whereRaw('lower(name) like ?', [$like])
                    ->orWhereRaw('lower(username) like ?', [$like]));
            })
            ->orderBy('name')
            ->paginate(24)
            ->withQueryString();

        $ids = $users->pluck('id')->all();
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

        return Inertia::render('Profile/Connections', [
            'owner' => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'avatar_url' => $user->avatar_path ? route('media.show', $user->avatar_path) : null,
                'is_self' => $me->id === $user->id,
            ],
            'tab' => $tab,
            'counts' => [
                'friends' => count($user->friendIds()),
                'followers' => $user->followers()->count(),
                'following' => $user->following()->count(),
            ],
            'q' => $q,
            'users' => [
                'data' => collect($users->items())
                    ->map(fn ($u) => (new PersonResource($u))->additional(['state_map' => $state])->toArray($request))
                    ->all(),
                'current_page' => $users->currentPage(),
                'last_page' => $users->lastPage(),
                'total' => $users->total(),
            ],
        ]);
    }

    public function edit(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Profile/Edit', [
            'profile' => [
                'name' => $user->name,
                'username' => $user->username,
                'bio' => $user->bio,
                'location' => $user->location,
                'website' => $user->website,
                'birth_date' => $user->birth_date?->toDateString(),
                'gender' => $user->gender,
                'avatar_url' => $user->avatar_path ? route('media.show', $user->avatar_path) : null,
                'cover_url' => $user->cover_photo_path ? route('media.show', $user->cover_photo_path) : null,
            ],
        ]);
    }

    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validated();

        $user->fill([
            'name' => $data['name'],
            'username' => $data['username'],
            'bio' => $data['bio'] ?? null,
            'location' => $data['location'] ?? null,
            'website' => $data['website'] ?? null,
            'birth_date' => $data['birth_date'] ?? null,
            'gender' => $data['gender'] ?? null,
        ]);

        if ($request->hasFile('avatar') && $request->file('avatar') instanceof UploadedFile) {
            $new = $this->media->storeImage($request->file('avatar'), 'avatars', 256, 256);
            $this->media->delete($user->avatar_path);
            $user->avatar_path = $new;
        }

        if ($request->hasFile('cover_photo') && $request->file('cover_photo') instanceof UploadedFile) {
            $new = $this->media->storeImage($request->file('cover_photo'), 'covers', 1400, 400);
            $this->media->delete($user->cover_photo_path);
            $user->cover_photo_path = $new;
        }

        $user->save();

        return redirect()->route('profile.show', $user)->with('success', 'Profile updated.');
    }
}
