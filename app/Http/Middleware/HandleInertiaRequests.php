<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        // Phase 9 badge counters (TASK-129) — TASK-155: Redis-cached 45 s,
        // explicitly flushed on notification/message writes so counters stay live.
        $unread = null;
        $unreadMessages = null;
        if ($user) {
            $unread = \Illuminate\Support\Facades\Cache::remember("zocial:badge:notif:{$user->id}", 45,
                fn () => $user->notifications()->whereNull('read_at')->count());
            $unreadMessages = \Illuminate\Support\Facades\Cache::remember("zocial:badge:msg:{$user->id}", 45,
                fn () => \App\Models\Message::query()
                    ->whereIn('conversation_id', $user->conversations()->select('conversations.id'))
                    ->where('sender_id', '!=', $user->id)
                    ->whereNull('read_at')
                    ->count());
        }

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user
                    ? $user->only('id', 'name', 'username', 'email') + ['avatar_url' => $user->avatar_url]
                    : null,
            ],
            'unreadNotifications' => $unread,
            'unreadMessages' => $unreadMessages,
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'info' => fn () => $request->session()->get('info'),
            ],
        ];
    }
}
