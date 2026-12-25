<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\NewFollower;
use App\Services\FriendService;
use App\Services\Notifier;
use App\Services\StatsCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FollowController extends Controller
{
    public function __construct(private readonly FriendService $friends)
    {
    }

    /** TASK-110: follow (idempotent). */
    public function store(Request $request, User $user): JsonResponse|RedirectResponse
    {
        $me = $request->user();

        $this->assertFollowable($me, $user);

        $exists = DB::table('followers')
            ->where(['follower_id' => $me->id, 'following_id' => $user->id])->exists();

        if (! $exists) {
            DB::table('followers')->insert([
                'follower_id' => $me->id,
                'following_id' => $user->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            Notifier::to($user, new NewFollower($me));

            StatsCache::forget($user->id); // TASK-155: followers_count changed
        }

        return $this->respond($request, $user, true);
    }

    /** TASK-110: unfollow. */
    public function destroy(Request $request, User $user): JsonResponse|RedirectResponse
    {
        $me = $request->user();

        $this->assertFollowable($me, $user);

        DB::table('followers')
            ->where(['follower_id' => $me->id, 'following_id' => $user->id])
            ->delete();

        StatsCache::forget($user->id); // TASK-155

        return $this->respond($request, $user, false);
    }

    private function assertFollowable(User $me, User $user): void
    {
        abort_if($me->id === $user->id, 403, 'You cannot follow yourself.');
        abort_if(! $user->is_active, 404);
        abort_if($this->friends->blockedEitherWay($me, $user), 403);
    }

    private function respond(Request $request, User $user, bool $following): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'is_following' => $following,
                'followers_count' => $user->followers()->count(),
            ]);
        }

        return back();
    }
}