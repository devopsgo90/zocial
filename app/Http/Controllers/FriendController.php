<?php

namespace App\Http\Controllers;

use App\Http\Resources\PersonResource;
use App\Models\Friendship;
use App\Models\User;
use App\Services\FriendService;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class FriendController extends Controller
{
    public function __construct(private readonly FriendService $friends) {}

    /** TASK-108: my friends grid (search/filter + pagination). */
    public function index(Request $request): Response
    {
        $me = $request->user();
        $q = trim((string) $request->query('q', ''));

        $query = User::query()
            ->whereIn('id', $this->friends->friendIdsOf($me))
            ->where('is_active', true)
            ->when($q !== '', function ($w) use ($q) {
                $like = '%'.mb_strtolower($q).'%';
                $w->where(fn ($x) => $x->whereRaw('lower(name) like ?', [$like])
                    ->orWhereRaw('lower(username) like ?', [$like]));
            })
            ->orderByRaw('lower(name)')
            ->paginate(24)
            ->withQueryString();

        $ids = $query->pluck('id')->all();
        $state = $this->buildState($me, $ids);

        return Inertia::render('Friends/Index', [
            'friends' => [
                'data' => $this->people($query, $state),
                'current_page' => $query->currentPage(),
                'last_page' => $query->lastPage(),
                'total' => $query->total(),
            ],
            'requestsCount' => Friendship::query()
                ->where('receiver_id', $me->id)->where('status', Friendship::STATUS_PENDING)->count(),
            'sentCount' => Friendship::query()
                ->where('sender_id', $me->id)->where('status', Friendship::STATUS_PENDING)->count(),
        ]);
    }

    /** TASK-109: received + sent pending requests. */
    public function requests(Request $request): Response
    {
        $me = $request->user();

        $received = Friendship::query()
            ->with('sender')
            ->where('receiver_id', $me->id)
            ->where('status', Friendship::STATUS_PENDING)
            ->latest('created_at')
            ->get();

        $sent = Friendship::query()
            ->with('receiver')
            ->where('sender_id', $me->id)
            ->where('status', Friendship::STATUS_PENDING)
            ->latest('created_at')
            ->get();

        $pack = function (Collection $items, string $rel) use ($me) {
            $ids = $items->map(fn (Friendship $f) => $f->{$rel}->id)->all();
            $state = $this->buildState($me, $ids);

            return $items->map(function (Friendship $f) use ($rel, $state) {
                $other = $f->{$rel};
                $person = (new PersonResource($other))
                    ->additional(['state_map' => [$other->id => $state[$other->id] ?? []]])
                    ->toArray(request());

                return $person + [
                    'friendship_id' => $f->id,
                    'requested_at' => $f->created_at?->toIso8601String(),
                ];
            })->all();
        };

        return Inertia::render('Friends/Requests', [
            'received' => $pack($received, 'sender'),
            'sent' => $pack($sent, 'receiver'),
        ]);
    }

    /** TASK-107/151: unfriend. */
    public function destroy(Request $request, User $user): JsonResponse|RedirectResponse
    {
        $me = $request->user();
        $this->authorize('unfriend', $user);

        $this->friends->remove($me, $user);

        return $request->expectsJson()
            ? response()->json(['status' => 'unfriended'])
            : back()->with('info', "You and {$user->name} are no longer friends.");
    }

    /** TASK-112: JSON suggestions for the sidebar widget. */
    public function suggestions(Request $request): JsonResponse
    {
        $dismissed = array_map('intval', (array) $request->query('exclude', []));
        // Cap + sanitise client-provided dismiss list
        $dismissed = array_slice(array_values(array_filter($dismissed)), 0, 50);

        $rows = $this->friends->suggestions($request->user(), 5, $dismissed);

        return response()->json([
            'data' => array_map(fn (array $r) => [
                'id' => $r['user']->id,
                'name' => $r['user']->name,
                'username' => $r['user']->username,
                'avatar_url' => $r['user']->avatar_path ? route('media.show', $r['user']->avatar_path) : null,
                'mutual_count' => $r['mutual'],
                'mutual_groups' => $r['mutual_groups'] ?? 0,
                'same_location' => $r['same_location'] ?? false,
            ], $rows),
        ]);
    }

    /**
     * Shared batch state builder: relationship flags + mutual counts.
     *
     * @param  array<int, int>  $ids
     * @return array<int, array<string, mixed>>
     */
    private function buildState(User $me, array $ids): array
    {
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

        return $state;
    }

    /** Flatten paginated PersonResources to plain arrays (no nested {data:...} wrapper). */
    private function people(Paginator $paginator, array $state): array
    {
        $request = request();

        return collect($paginator->items())
            ->map(fn ($u) => (new PersonResource($u))->additional(['state_map' => $state])->toArray($request))
            ->all();
    }
}
