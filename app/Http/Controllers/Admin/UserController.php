<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\Comment;
use App\Models\ContentModeration;
use App\Models\Post;
use App\Models\User;
use App\Notifications\AccountStatus;
use App\Services\AuditLogger;
use App\Services\Notifier;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * TASK-249/250/251 — owner user management (plan B.7).
 *
 * The portal's ONLY account actions are Suspend and Reactivate: no route,
 * controller method, or button can delete or edit a user (locked by
 * AdminUserManagementTest::test_no_delete_or_edit...). Suspension is
 * orthogonal to self-deactivation: the users row is never soft-deleted or
 * restored from here, only the two suspension columns change.
 *
 * User ids are plain int route params resolved with withTrashed() — the
 * owner must be able to inspect a deactivated account (and lift a suspension
 * set while it was deactivated), which implicit binding would 404.
 */
class UserController extends Controller
{
    private const SORTS = [
        'registered' => 'created_at',
        'last_seen' => 'last_seen_at',
        'username' => 'username',
    ];

    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', 'all');
        $sort = self::SORTS[(string) $request->query('sort', 'registered')] ?? self::SORTS['registered'];
        $direction = $request->query('direction') === 'asc' ? 'asc' : 'desc';

        if (! in_array($status, ['all', 'active', 'suspended', 'deactivated'], true)) {
            $status = 'all';
        }

        $query = User::query()->withTrashed()
            // Owner-facing counters are true totals: the published-content
            // global scope (and soft-delete) must not shrink them here.
            ->withCount([
                'posts' => fn (Builder $q) => $q->withoutGlobalScopes(),
                'comments' => fn (Builder $q) => $q->withoutGlobalScopes(),
                'friends',
            ]);

        if ($q !== '') {
            $like = '%'.mb_strtolower($q).'%';
            $query->where(function (Builder $inner) use ($like) {
                $inner->where('name', 'ilike', $like)
                    ->orWhere('username', 'ilike', $like)
                    ->orWhere('email', 'ilike', $like);
            });
        }

        $counts = [
            'all' => User::withTrashed()->count(),
            'active' => User::whereNull('suspended_at')->whereNull('deleted_at')->count(),
            'suspended' => User::whereNotNull('suspended_at')->count(),
            'deactivated' => User::onlyTrashed()->count(),
        ];

        match ($status) {
            'active' => $query->whereNull('suspended_at')->whereNull('deleted_at'),
            'suspended' => $query->whereNotNull('suspended_at'),
            'deactivated' => $query->whereNotNull('deleted_at'),
            default => null,
        };

        $users = $query->orderBy($sort, $direction)->paginate(25)->withQueryString();

        return Inertia::render('Admin/Users/Index', [
            'title' => 'Users',
            'users' => $users->getCollection()->map(fn (User $u): array => $this->summary($u))->values(),
            'pagination' => $this->pagination($users),
            'filters' => ['q' => $q, 'status' => $status, 'sort' => array_search($sort, self::SORTS, true), 'direction' => $direction],
            'counts' => $counts,
        ]);
    }

    public function show(Request $request, int $user): Response
    {
        $target = User::withTrashed()->findOrFail($user);

        $posts = $target->posts()
            ->withoutGlobalScopes()
            ->latest()
            ->limit(10)
            ->get(['id', 'content', 'moderation_status', 'visibility', 'created_at', 'deleted_at']);

        $comments = $target->comments()
            ->withoutGlobalScopes()
            ->latest()
            ->limit(5)
            ->get(['id', 'body', 'post_id', 'moderation_status', 'created_at', 'deleted_at']);

        return Inertia::render('Admin/Users/Show', [
            'title' => $target->username ?? 'User',
            'user' => $this->detail($target),
            'posts' => $posts->map(fn (Post $p): array => [
                'id' => $p->id,
                'excerpt' => $p->content ? mb_substr((string) $p->content, 0, 160) : '📷 Media post',
                'moderation_status' => $p->moderation_status,
                'visibility' => $p->visibility,
                'created_at' => $p->created_at?->toIso8601String(),
                'removed' => $p->deleted_at !== null,
                'moderation' => ContentModeration::query()
                    ->where('moderatable_type', Post::class)
                    ->where('moderatable_id', $p->id)
                    ->first(['status', 'categories', 'risk_score']),
            ]),
            'comments' => $comments->map(fn ($c): array => [
                'id' => $c->id,
                'excerpt' => mb_substr((string) $c->body, 0, 120),
                'post_id' => $c->post_id,
                'moderation_status' => $c->moderation_status,
                'created_at' => $c->created_at?->toIso8601String(),
                'removed' => $c->deleted_at !== null,
            ]),
            'actions' => AdminAuditLog::query()
                ->where('target_type', User::class)
                ->where('target_id', $target->id)
                ->where('action', 'like', 'users.%')
                ->latest()
                ->limit(10)
                ->get()
                ->map(fn (AdminAuditLog $l): array => [
                    'label' => $l->action,
                    'created_at' => $l->created_at?->toIso8601String(),
                    'detail' => $l->metadata['reason'] ?? null,
                ]),
        ]);
    }

    public function suspend(Request $request, int $user): RedirectResponse
    {
        $data = $request->validate([
            'confirm' => ['required', 'boolean', 'accepted'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $target = User::withTrashed()->findOrFail($user);
        $target->suspend($data['reason']);

        AuditLogger::record('users.suspended', auth('owner')->user(), User::class, $target->id, [
            'username' => $target->username,
            'reason' => $data['reason'],
        ]);

        Notifier::to($target, new AccountStatus($target, 'suspended', 'Your account has been suspended: '.$data['reason']));

        return back()->with('success', 'User suspended.');
    }

    public function reactivate(Request $request, int $user): RedirectResponse
    {
        $request->validate(['confirm' => ['required', 'boolean', 'accepted']]);

        $target = User::withTrashed()->findOrFail($user);
        $target->reactivate();

        AuditLogger::record('users.reactivated', auth('owner')->user(), User::class, $target->id, [
            'username' => $target->username,
        ]);

        Notifier::to($target, new AccountStatus($target, 'active', 'Your account suspension has been lifted.'));

        return back()->with('success', 'Suspension lifted.');
    }

    private function summary(User $u): array
    {
        return [
            'id' => $u->id,
            'name' => $u->name,
            'username' => $u->username,
            'email' => $u->email,
            'avatar_url' => $u->avatar_path ? route('admin.user_media.show', $u->avatar_path) : null,
            'registered_at' => $u->created_at?->toIso8601String(),
            'last_seen_at' => $u->last_seen_at?->toIso8601String(),
            'status' => $this->status($u),
            'posts_count' => (int) ($u->posts_count ?? 0),
            'comments_count' => (int) ($u->comments_count ?? 0),
            'friends_count' => (int) ($u->friends_count ?? 0),
        ];
    }

    private function detail(User $u): array
    {
        return $this->summary($u) + [
            'bio' => $u->bio,
            'location' => $u->location,
            'website' => $u->website,
            'is_active' => (bool) $u->is_active,
            'email_verified_at' => $u->email_verified_at?->toIso8601String(),
            'suspended_at' => $u->suspended_at?->toIso8601String(),
            'suspension_reason' => $u->suspension_reason,
            'deleted_at' => $u->deleted_at?->toIso8601String(),
            'moderation_cases' => ContentModeration::query()
                ->whereIn('moderatable_type', [Post::class, Comment::class])
                ->whereIn('moderatable_id', $u->posts()->withoutGlobalScopes()->pluck('id'))
                ->count(),
        ];
    }

    private function status(User $u): string
    {
        return match (true) {
            $u->trashed() => 'deactivated',
            $u->isSuspended() => 'suspended',
            default => 'active',
        };
    }

    private function pagination(LengthAwarePaginator $page): array
    {
        return [
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'total' => $page->total(),
            'from' => $page->firstItem(),
            'to' => $page->lastItem(),
            'first' => $page->url(1),
            'prev' => $page->previousPageUrl(),
            'next' => $page->nextPageUrl(),
            'last' => $page->url($page->lastPage()),
        ];
    }
}
