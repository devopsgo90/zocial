<?php

namespace App\Http\Controllers;

use App\Http\Requests\HandleFriendRequestRequest;
use App\Http\Requests\SendFriendRequestRequest;
use App\Models\Friendship;
use App\Models\User;
use App\Services\FriendService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FriendRequestController extends Controller
{
    public function __construct(private readonly FriendService $friends)
    {
    }

    /** TASK-104: send a friend request (JSON from cards, form from profile). */
    public function store(SendFriendRequestRequest $request): JsonResponse|RedirectResponse
    {
        $receiver = User::findOrFail((int) $request->validated('receiver_id'));

        $result = $this->friends->send($request->user(), $receiver);

        $message = match ($result['status']) {
            'created' => ['success', "Friend request sent to {$receiver->name}."],
            'already_friends' => ['info', "You are already friends with {$receiver->name}."],
            'already_sent' => ['info', 'You already requested to follow — wait for a reply.'],
            'pending_from_them' => ['info', "{$receiver->name} already sent you a request — accept it instead."],
            default => ['error', 'This user cannot be added as a friend.'],
        };
        [$key, $text] = $message;

        if ($request->expectsJson()) {
            return response()->json(
                ['status' => $result['status'], 'message' => $text],
                $result['status'] === 'invalid' ? 422 : 200,
            );
        }

        return back()->with($key, $text);
    }

    /** TASK-105: receiver accepts or rejects. */
    public function update(HandleFriendRequestRequest $request, Friendship $friendship): JsonResponse|RedirectResponse
    {
        $me = $request->user();
        abort_unless($friendship->status === Friendship::STATUS_PENDING, 404);
        $this->authorize('handle', $friendship);

        $action = $request->validated('action');

        if ($action === 'accept') {
            $this->friends->accept($me, $friendship);
            $msg = ['success', 'You are now friends.'];
        } else {
            $this->friends->reject($me, $friendship);
            $msg = ['info', 'Friend request declined.'];
        }

        return $request->expectsJson()
            ? response()->json(['status' => $action])
            : back()->with(...$msg);
    }

    /** TASK-106: sender cancels; receiver may also remove via delete. */
    public function destroy(Request $request, Friendship $friendship): JsonResponse|RedirectResponse
    {
        $me = $request->user();
        abort_unless($friendship->status === Friendship::STATUS_PENDING, 404);
        $this->authorize('remove', $friendship);

        if ($me->id === $friendship->sender_id) {
            $this->friends->cancel($me, $friendship);
            $msg = ['info', 'Friend request cancelled.'];
        } else {
            $this->friends->reject($me, $friendship);
            $msg = ['info', 'Friend request declined.'];
        }

        return $request->expectsJson()
            ? response()->json(['status' => 'removed'])
            : back()->with(...$msg);
    }
}
