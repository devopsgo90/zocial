<?php

namespace App\Http\Controllers;

use App\Events\MessageSent;
use App\Http\Requests\StartConversationRequest;
use App\Http\Requests\StoreMessageRequest;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Notifications\MessageReceived;
use App\Services\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Phase 9 DMs (TASK-119..126). 1:1 conversations only; group chats reuse
 * the same tables in Phase 10.
 */
class MessageController extends Controller
{
    /** TASK-120: inbox — sorted by recent activity + unread badges + search. */
    public function index(Request $request): Response
    {
        $me = $request->user();
        $q = trim((string) $request->query('q', ''));

        $conversations = $q !== ''
            ? $this->filteredConversations($me, $q)
            : $me->conversations()
                ->with(['latestMessage.sender', 'members'])
                ->orderByRaw('coalesce(last_message_at, conversations.created_at) desc')
                ->paginate(25)
                ->withQueryString();

        $convIds = $conversations->pluck('id')->all();
        $unread = Message::query()
            ->whereIn('conversation_id', $convIds)
            ->where('sender_id', '!=', $me->id)
            ->whereNull('read_at')
            ->groupBy('conversation_id')
            ->select('conversation_id', DB::raw('count(*) as c'))
            ->pluck('c', 'conversation_id');

        $data = $conversations->getCollection()->map(function (Conversation $c) use ($me, $unread) {
            $other = $c->members->firstWhere('id', '!=', $me->id);

            return [
                'id' => $c->id,
                'other_user' => $other ? [
                    'id' => $other->id,
                    'name' => $other->name,
                    'username' => $other->username,
                    'avatar_url' => $other->avatar_path ? route('media.show', $other->avatar_path) : null,
                    'online' => $other->is_online,
                ] : null,
                'last_message' => $c->latestMessage?->body,
                'last_message_sender' => $c->latestMessage && $c->latestMessage->sender_id === $me->id ? 'me' : 'them',
                'last_message_at' => ($c->latestMessage?->created_at ?? $c->last_message_at)?->toIso8601String(),
                'unread_count' => (int) ($unread[$c->id] ?? 0),
            ];
        })->values()->all();

        // exclude conversations with soft-deleted / deactivated partners
        $data = array_values(array_filter($data, fn ($row) => $row['other_user'] !== null));

        return Inertia::render('Messages/Index', [
            'conversations' => [
                'data' => $data,
                'current_page' => $conversations->currentPage(),
                'last_page' => $conversations->lastPage(),
                'total' => $conversations->total(),
            ],
            'q' => $q,
            'unreadTotal' => (int) $unread->sum(),
        ]);
    }

    /** TASK-126: JSON people picker for the compose modal. */
    public function search(Request $request): JsonResponse
    {
        $me = $request->user();
        $q = trim((string) $request->query('q', ''));

        $query = User::query()
            ->where('is_active', true)
            ->whereKeyNot($me->id)
            ->when($q !== '', function ($w) use ($q) {
                $like = '%'.mb_strtolower($q).'%';
                $w->where(fn ($x) => $x->whereRaw('lower(name) like ?', [$like])
                    ->orWhereRaw('lower(username) like ?', [$like]));
            })
            // friends first, then alphabetical
            ->orderByRaw('case when id in (select case when sender_id = ? then receiver_id else sender_id end from friendships where status = ? and (sender_id = ? or receiver_id = ?)) then 0 else 1 end',
                [$me->id, 'accepted', $me->id, $me->id])
            ->orderBy('name')
            ->limit(12)
            ->get();

        return response()->json([
            'data' => $query->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'username' => $u->username,
                'avatar_url' => $u->avatar_path ? route('media.show', $u->avatar_path) : null,
                'online' => $u->is_online,
            ])->all(),
        ]);
    }

    /** TASK-126: start/find a 1:1 conversation (used by profile "Message"). */
    public function compose(Request $request, User $user): RedirectResponse
    {
        $me = $request->user();
        $this->authorize('start', $user);

        $conversation = Conversation::oneToOne($me, $user);

        return redirect()->route('messages.show', $conversation->id);
    }

    /** TASK-121 + 123: thread view; opening marks incoming messages read. */
    public function show(Request $request, Conversation $conversation): Response
    {
        $me = $request->user();
        $this->authorize('view', $conversation);

        $conversation->members()->updateExistingPivot($me->id, ['last_read_at' => now()]);
        $conversation->messages()
            ->where('sender_id', '!=', $me->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
        \Illuminate\Support\Facades\Cache::forget("zocial:badge:msg:{$me->id}"); // TASK-155

        return Inertia::render('Messages/Show', [
            'conversation' => $this->conversationPayload($conversation, $me),
            'initialPage' => $this->historyPayload($conversation, $me, null),
        ]);
    }

    /** TASK-121: older pages (scroll-up). */
    public function history(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('view', $conversation);

        return response()->json(
            $this->historyPayload($conversation, $request->user(), $request->query('before') ? (int) $request->query('before') : null)
        );
    }

    /** TASK-122/151/152: start (or reuse) a 1:1 thread and send the first message. */
    public function start(StartConversationRequest $request): JsonResponse|RedirectResponse
    {
        $me = $request->user();
        $recipient = User::findOrFail((int) $request->validated('receiver_id'));
        $this->authorize('start', $recipient);

        $conversation = Conversation::oneToOne($me, $recipient);

        return $this->dispatch($request, $me, $conversation, $recipient, $request->validated('body'));
    }

    /** TASK-122/151/152: send into an existing thread (JSON optimistic). */
    public function store(StoreMessageRequest $request, Conversation $conversation): JsonResponse|RedirectResponse
    {
        $me = $request->user();
        $this->authorize('send', $conversation);
        $conversation->loadMissing('members');
        $recipient = $conversation->members->firstWhere('id', '!=', $me->id);

        return $this->dispatch($request, $me, $conversation, $recipient, $request->validated('body'));
    }

    private function dispatch(Request $request, User $me, Conversation $conversation, ?User $recipient, string $body): JsonResponse|RedirectResponse
    {
        $message = DB::transaction(function () use ($conversation, $me, $body) {
            $message = $conversation->messages()->create([
                'conversation_id' => $conversation->id,
                'sender_id' => $me->id,
                'body' => $body,
            ]);
            $conversation->forceFill(['last_message_at' => $message->created_at])->save();

            return $message;
        });

        event(new MessageSent($conversation, $message));

        // TASK-155: recipient's unread-message badge just changed.
        if ($recipient && $recipient->id !== $me->id) {
            \Illuminate\Support\Facades\Cache::forget("zocial:badge:msg:{$recipient->id}");
        }
        \Illuminate\Support\Facades\Cache::forget("zocial:badge:msg:{$me->id}");

        // Notify once per unread burst: skip while earlier unread pings wait.
        if ($recipient && $recipient->id !== $me->id) {
            $priorUnread = Message::query()
                ->where('conversation_id', $conversation->id)
                ->where('sender_id', $me->id)
                ->whereKeyNot($message->id)
                ->whereNull('read_at')
                ->exists();
            if (! $priorUnread) {
                Notifier::to($recipient, new MessageReceived($me, $message, $conversation));
            }
        }

        $payload = [
            'id' => $message->id,
            'conversation_id' => $conversation->id,
            'sender_id' => $me->id,
            'body' => $message->body,
            'is_me' => true,
            'created_at' => $message->created_at->toIso8601String(),
            'read_at' => null,
        ];

        if ($request->expectsJson()) {
            return response()->json(['message' => $payload, 'conversation_id' => $conversation->id]);
        }

        return redirect()->route('messages.show', $conversation->id);
    }

    /** TASK-123: explicit mark-read endpoint (poller while thread is open). */
    public function read(Request $request, Conversation $conversation): JsonResponse
    {
        $me = $request->user();
        $this->authorize('view', $conversation);

        $conversation->members()->updateExistingPivot($me->id, ['last_read_at' => now()]);
        $n = $conversation->messages()
            ->where('sender_id', '!=', $me->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        \Illuminate\Support\Facades\Cache::forget("zocial:badge:msg:{$me->id}"); // TASK-155

        return response()->json(['marked' => $n]);
    }

    /* ------------------------------------------------------------------ */

    private function filteredConversations(User $me, string $q)
    {
        $like = '%'.mb_strtolower($q).'%';

        $paginator = $me->conversations()
            ->with(['latestMessage.sender', 'members'])
            ->whereHas('members', function ($m) use ($like, $me) {
                $m->where('users.id', '!=', $me->id)
                    ->where(fn ($x) => $x->whereRaw('lower(users.name) like ?', [$like])
                        ->orWhereRaw('lower(users.username) like ?', [$like]));
            })
            ->orderByRaw('coalesce(last_message_at, conversations.created_at) desc')
            ->paginate(25)
            ->withQueryString();

        return $paginator;
    }

    /** @return array<string, mixed> */
    private function conversationPayload(Conversation $conversation, User $me): array
    {
        $conversation->loadMissing('members');
        $other = $conversation->members->firstWhere('id', '!=', $me->id);

        return [
            'id' => $conversation->id,
            'other_user' => $other ? [
                'id' => $other->id,
                'name' => $other->name,
                'username' => $other->username,
                'avatar_url' => $other->avatar_path ? route('media.show', $other->avatar_path) : null,
                'online' => $other->is_online,
            ] : null,
        ];
    }

    /** @return array<string, mixed> */
    private function historyPayload(Conversation $conversation, User $me, ?int $beforeId): array
    {
        $rows = Message::query()
            ->with('sender')
            ->where('conversation_id', $conversation->id)
            ->when($beforeId, fn ($w) => $w->where('id', '<', $beforeId))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->limit(30)
            ->get();

        $data = $rows->sortBy(fn ($m) => [$m->created_at->timestamp, $m->id])->map(fn (Message $m) => [
            'id' => $m->id,
            'conversation_id' => $m->conversation_id,
            'sender' => [
                'id' => $m->sender->id,
                'name' => $m->sender->name,
                'username' => $m->sender->username,
                'avatar_url' => $m->sender->avatar_path ? route('media.show', $m->sender->avatar_path) : null,
            ],
            'body' => $m->body,
            'is_me' => $m->sender_id === $me->id,
            'created_at' => $m->created_at->toIso8601String(),
            'read_at' => $m->read_at?->toIso8601String(),
        ])->values()->all();

        return [
            'data' => $data,
            'oldest_id' => $rows->min('id'),
            'has_more' => $rows->count() === 30,
        ];
    }
}
