<?php

namespace App\Http\Middleware;

use App\Models\Message;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     */
    protected $rootView = 'app';

    /**
     * TASK-207: the owner console runs on its own host with its own root
     * view (admin.app) and entry (admin.tsx); everything else keeps 'app'.
     */
    public function rootView(Request $request): string
    {
        return $this->isAdminHost($request) ? 'admin.app' : $this->rootView;
    }

    private function isAdminHost(Request $request): bool
    {
        return $request->getHost() === (string) config('admin.domain');
    }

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
        $isAdmin = $this->isAdminHost($request);

        // The owner guard (admin host) shares the session machinery but is
        // not a social user — never run user notifications/badges for it.
        $user = $request->user();
        if ($user === null && $isAdmin) {
            $user = Auth::guard('owner')->user();
        }
        $isSocialUser = $user instanceof User;

        // The owner guard (admin host) shares the session machinery but is
        // not a social user — never run user notifications/badges for it.
        $unread = null;
        $unreadMessages = null;
        if ($isSocialUser) {
            // Phase 9 badge counters (TASK-129) — TASK-155: Redis-cached 45 s,
            // explicitly flushed on notification/message writes so counters stay live.
            $unread = Cache::remember("zocial:badge:notif:{$user->id}", 45,
                fn () => $user->notifications()->whereNull('read_at')->count());
            $unreadMessages = Cache::remember("zocial:badge:msg:{$user->id}", 45,
                fn () => Message::query()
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
                    ? ($isSocialUser
                        ? $user->only('id', 'name', 'username', 'email') + ['avatar_url' => $user->avatar_url]
                        : $user->only('id', 'name', 'email'))
                    : null,
                'is_owner' => $isAdmin && $user !== null,
            ],
            'unreadNotifications' => $unread,
            'unreadMessages' => $unreadMessages,
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'info' => fn () => $request->session()->get('info'),
            ],
            ...($isAdmin ? ['csrfToken' => $request->session()->token()] : []),
        ];
    }
}
