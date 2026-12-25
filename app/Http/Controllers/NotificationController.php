<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Inertia;
use Inertia\Response;

/**
 * TASK-128..131: notification list, badge counters, read-state ops.
 * Payloads come from ZocialNotification::toDatabase (kind, actor, url...).
 */
class NotificationController extends Controller
{
    public function index(Request $request): Response|JsonResponse
    {
        $me = $request->user();

        $query = $me->notifications()
            ->when($request->query('filter') === 'unread', fn ($w) => $w->whereNull('read_at'))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        $data = $query->getCollection()
            ->when($request->query('since'), function ($c, $since) {
                // newest-first list trimmed to items after the given id (poller)
                $seen = false;

                return $c->filter(function ($n) use (&$seen, $since) {
                    if ($n->id === $since) {
                        $seen = true;
                    }

                    return ! $seen;
                });
            })
            ->map(fn (DatabaseNotification $n) => $this->shape($n))
            ->values()
            ->all();

        if ($request->expectsJson()) {
            return response()->json([
                'data' => $data,
                'current_page' => $query->currentPage(),
                'last_page' => $query->lastPage(),
                'unread' => $me->notifications()->whereNull('read_at')->count(),
            ]);
        }

        return Inertia::render('Notifications/Index', [
            'notifications' => [
                'data' => $data,
                'current_page' => $query->currentPage(),
                'last_page' => $query->lastPage(),
                'total' => $query->total(),
            ],
            'filter' => $request->query('filter') === 'unread' ? 'unread' : 'all',
            'unreadCount' => $me->notifications()->whereNull('read_at')->count(),
        ]);
    }

    /** TASK-129: polled badge counts (messages + notifications). TASK-155: cached. */
    public function count(Request $request): JsonResponse
    {
        $me = $request->user();

        return response()->json([
            'notifications' => \Illuminate\Support\Facades\Cache::remember("zocial:badge:notif:{$me->id}", 45,
                fn () => $me->notifications()->whereNull('read_at')->count()),
            'messages' => \Illuminate\Support\Facades\Cache::remember("zocial:badge:msg:{$me->id}", 45,
                fn () => \App\Models\Message::query()
                    ->whereIn('conversation_id', $me->conversations()->select('conversations.id'))
                    ->where('sender_id', '!=', $me->id)
                    ->whereNull('read_at')
                    ->count()),
        ]);
    }

    /** TASK-130: mark one read/unread. */
    public function read(Request $request, DatabaseNotification $notification): JsonResponse
    {
        abort_unless($notification->notifiable_id === $request->user()->id, 403);

        if ($request->input('action') === 'unread') {
            $notification->markAsUnread();
        } else {
            $notification->markAsRead();
        }

        \Illuminate\Support\Facades\Cache::forget("zocial:badge:notif:{$request->user()->id}"); // TASK-155

        return response()->json([
            'id' => $notification->id,
            'read_at' => $notification->fresh()->read_at?->toIso8601String(),
            'unread' => $request->user()->notifications()->whereNull('read_at')->count(),
        ]);
    }

    /** TASK-130: batch mark all read. */
    public function readAll(Request $request): JsonResponse|RedirectResponse
    {
        $me = $request->user();
        $count = 0;

        $me->notifications()->whereNull('read_at')->chunkById(200, function ($rows) use (&$count) {
            foreach ($rows as $n) {
                $n->markAsRead();
                $count++;
            }
        });

        \Illuminate\Support\Facades\Cache::forget("zocial:badge:notif:{$me->id}"); // TASK-155

        if ($request->expectsJson()) {
            return response()->json(['marked' => $count]);
        }

        return back()->with('success', "Marked {$count} notifications as read.");
    }

    /** @return array<string, mixed> */
    private function shape(DatabaseNotification $n): array
    {
        $d = (array) $n->data;

        return [
            'id' => $n->id,
            'type' => $d['kind'] ?? 'group_activity',
            'actor' => $d['actor'] ?? null,
            'subject_type' => $d['subject_type'] ?? null,
            'subject_id' => isset($d['subject_id']) ? (int) $d['subject_id'] : null,
            'excerpt' => $d['excerpt'] ?? '',
            'url' => $d['url'] ?? '/notifications',
            'read_at' => $n->read_at?->toIso8601String(),
            'created_at' => $n->created_at?->toIso8601String(),
        ];
    }
}
