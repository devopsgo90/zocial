<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\ContentModeration;
use App\Models\Event;
use App\Models\ModerationEvent;
use App\Models\Post;
use App\Services\AuditLogger;
use App\Services\Moderation\Category;
use App\Services\ModerationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * TASK-231/232: the moderation console. Every read is owner-guarded by the
 * route stack; every decision writes moderation_events + admin_audit_logs in
 * one transaction through ModerationService::review().
 */
class ModerationController extends Controller
{
    public function __construct(private readonly ModerationService $moderation) {}

    public function index(Request $request): Response
    {
        $tab = $request->query('tab', 'pending');
        $tab = in_array($tab, ['pending', 'flagged', 'approved', 'rejected'], true) ? $tab : 'pending';
        $type = $request->query('type'); // post|comment|null

        $counts = [
            'pending' => ContentModeration::where('status', 'pending')->count(),
            'flagged' => ContentModeration::where('status', 'flagged')->count(),
            'approved' => ContentModeration::where('status', 'approved')->count(),
            'rejected' => ContentModeration::where('status', 'rejected')->count(),
        ];

        // NOTE: 'moderatable.media' must NOT be eager-loaded: moderatable is a
        // morph (Post|Comment) and Comment has no media() relation — the eager
        // load threw RelationNotFoundException on any tab mixing comments in.
        // itemPayload lazy-loads media only for Post rows.
        $items = ContentModeration::with('moderatable.user')
            ->where('status', $tab)
            ->when($type, fn ($q) => $q->where(
                'moderatable_type',
                match ($type) {
                    'post' => Post::class, 'event' => Event::class, default => Comment::class
                },
            ))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('Admin/Moderation/Index', [
            'title' => 'Moderation',
            'tab' => $tab,
            'type' => $type,
            'counts' => $counts,
            'items' => collect($items->items())->map(fn (ContentModeration $mod) => $this->itemPayload($mod))->values(),
            'pagination' => [
                'current_page' => $items->currentPage(),
                'last_page' => $items->lastPage(),
                'per_page' => $items->perPage(),
                'total' => $items->total(),
                'from' => $items->firstItem(),
                'to' => $items->lastItem(),
                'first' => $items->url(1),
                'prev' => $items->previousPageUrl(),
                'next' => $items->nextPageUrl(),
                'last' => $items->url($items->lastPage()),
            ],
        ]);
    }

    public function show(ContentModeration $moderation): Response
    {
        $moderation->load('events');

        // The morph relation applies the ModeratedContent global scope, which
        // hides flagged/removed items from the owner too. Resolve unfiltered.
        $item = $this->resolveItem($moderation->moderatable_type, $moderation->moderatable_id);
        $item?->load('user');
        if ($item instanceof Post) {
            $item->load('media');
        }

        return Inertia::render('Admin/Moderation/Show', [
            'title' => 'Moderation #'.$moderation->id,
            'moderation' => $this->itemPayload($moderation, $item),
            // Show.tsx renders categories/risk_score/author/excerpt per row;
            // a lean map here used to crash the page (undefined .length).
            'history' => $moderation->events->map(fn (ModerationEvent $event) => [
                'id' => $event->id,
                'event' => $event->event,
                'created_at' => $event->created_at?->toIso8601String(),
                'payload' => $event->payload ?? [],
                'moderation_id' => $moderation->id,
                'moderation_status' => $moderation->status,
                'content_type' => $moderation->moderatable_type,
                'content_id' => $moderation->moderatable_id,
                'author' => $item?->user
                    ? ['name' => $item->user->name, 'username' => $item->user->username]
                    : null,
                'excerpt' => $this->excerpt($item),
                'categories' => $event->payload['categories'] ?? $moderation->categories ?? [],
                'risk_score' => (float) ($event->payload['risk_score'] ?? $moderation->risk_score),
            ])->all(),
            'author' => $item?->user ? [
                'id' => $item->user->id,
                'name' => $item->user->name,
                'username' => $item->user->username,
                'avatar_url' => $item->user->avatar_path ? route('admin.user_media.show', $item->user->avatar_path) : null,
                'members_since' => $item->user->created_at?->toIso8601String(),
                'posts_total' => Post::withoutGlobalScope(Post::GLOBAL_SCOPE)->where('user_id', $item->user->id)->count(),
                'posts_approved' => Post::withoutGlobalScope(Post::GLOBAL_SCOPE)
                    ->where('user_id', $item->user->id)
                    ->where('moderation_status', Post::MODERATION_APPROVED)
                    ->count(),
                'recent_posts' => Post::withoutGlobalScope(Post::GLOBAL_SCOPE)
                    ->where('user_id', $item->user->id)
                    ->latest('id')
                    ->limit(5)
                    ->get(['id', 'content', 'moderation_status', 'created_at'])
                    ->map(fn ($post) => [
                        'id' => $post->id,
                        'excerpt' => Str::limit((string) $post->content, 160),
                        'status' => $post->moderation_status,
                        'created_at' => $post->created_at?->toIso8601String(),
                    ])->all(),
            ] : null,
        ]);
    }

    public function history(Request $request): Response
    {
        $events = ModerationEvent::with('moderation')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('Admin/Moderation/History', [
            'title' => 'Moderation history',
            'events' => collect($events->items())->map(function ($event) {
                $moderation = $event->moderation;
                $item = $this->resolveItem(
                    (string) $moderation?->moderatable_type,
                    $moderation?->moderatable_id ?? 0,
                );
                $item?->load('user');

                return [
                    'id' => $event->id,
                    'event' => $event->event,
                    'created_at' => $event->created_at?->toIso8601String(),
                    'payload' => $event->payload ?? [],
                    'moderation_id' => $event->moderation_id,
                    'moderation_status' => $moderation?->status,
                    'content_type' => $moderation?->moderatable_type,
                    'content_id' => $moderation?->moderatable_id,
                    'author' => $item?->user ? [
                        'name' => $item->user->name,
                        'username' => $item->user->username,
                    ] : null,
                    'excerpt' => $this->excerpt($item),
                    'categories' => $moderation?->categories ?? [],
                    'risk_score' => (float) ($moderation?->risk_score ?? 0),
                ];
            })->values(),
            'pagination' => [
                'current_page' => $events->currentPage(),
                'last_page' => $events->lastPage(),
                'total' => $events->total(),
                'from' => $events->firstItem(),
                'to' => $events->lastItem(),
                'first' => $events->url(1),
                'prev' => $events->previousPageUrl(),
                'next' => $events->nextPageUrl(),
                'last' => $events->url($events->lastPage()),
            ],
        ]);
    }

    public function approve(Request $request, ContentModeration $moderation): RedirectResponse
    {
        return $this->decide($request, $moderation, 'approved', 'Approve');
    }

    public function reject(Request $request, ContentModeration $moderation): RedirectResponse
    {
        return $this->decide($request, $moderation, 'rejected', 'Reject');
    }

    public function remove(Request $request, ContentModeration $moderation): RedirectResponse
    {
        return $this->decide($request, $moderation, 'removed', 'Remove published content');
    }

    private function decide(
        Request $request,
        ContentModeration $moderation,
        string $status,
        string $button,
    ): RedirectResponse {
        $request->validate([
            'confirm' => ['required', 'boolean', 'accepted'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $item = $this->resolveItem($moderation->moderatable_type, $moderation->moderatable_id);

        if ($item === null) {
            return back()->with('error', 'This content no longer exists.');
        }

        $this->moderation->review($item, $status, $request->input('note'));

        AuditLogger::record(
            'moderation.'.$status,
            auth('owner')->user(),
            $moderation->moderatable_type,
            $moderation->moderatable_id,
            [
                'moderation_id' => $moderation->id,
                'button' => $button,
                'note' => $request->input('note'),
            ],
        );

        return back()->with('success', 'Item '.$status.'.');
    }

    /**
     * @return array<string, mixed>
     */
    private function itemPayload(ContentModeration $mod, Post|Comment|Event|null $item = null): array
    {
        $item ??= $this->resolveItem($mod->moderatable_type, $mod->moderatable_id);
        $media = [];

        if ($item instanceof Post) {
            foreach ($item->media->take(6) as $medium) {
                $media[] = [
                    'id' => $medium->id,
                    'type' => $medium->file_type,
                    'url' => route('admin.moderation.media', $medium),
                    'thumb_url' => $medium->thumbnail_path ? route('admin.moderation.media', $medium) : null,
                ];
            }
        }

        return [
            'id' => $mod->id,
            'content_type' => $mod->moderatable_type,
            'content_id' => $mod->moderatable_id,
            'kind' => match (true) {
                $item instanceof Post => 'post', $item instanceof Comment => 'comment', $item instanceof Event => 'event', default => 'deleted'
            },
            'status' => $mod->status,
            'categories' => $mod->categories ?? [],
            'category_labels' => array_map(
                fn (string $category): string => Category::fromValue($category)->label(),
                $mod->categories ?? [],
            ),
            'risk_score' => (float) $mod->risk_score,
            'decided_by_owner' => (bool) $mod->decided_by_owner,
            'decision_note' => $mod->decision_note,
            'provider' => $mod->provider,
            'created_at' => $mod->created_at?->toIso8601String(),
            'updated_at' => $mod->updated_at?->toIso8601String(),
            'author' => $item?->user ? [
                'id' => $item->user->id,
                'name' => $item->user->name,
                'username' => $item->user->username,
                'avatar_url' => $item->user->avatar_path ? route('admin.user_media.show', $item->user->avatar_path) : null,
            ] : null,
            'excerpt' => $this->excerpt($item),
            'content' => $item === null ? null : ($item instanceof Event ? trim($item->title.'\n\n'.$item->moderatedText()) : ($item instanceof Post ? (string) $item->content : (string) $item->body)),
            'post_id' => $item instanceof Post ? $item->id : ($item instanceof Comment ? $item->post_id : null),
            'event_slug' => $item instanceof Event ? $item->slug : null,
            // Absolute public-host link: the console lives on the admin
            // domain, so relative /posts|/events URLs would 404 at the host
            // boundary (pre-existing quirk fixed alongside S2).
            'public_url' => $item instanceof Post
                ? rtrim((string) config('app.url'), '/').'/posts/'.$item->id
                : ($item instanceof Event
                    ? rtrim((string) config('app.url'), '/').'/events/'.$item->slug
                    : ($item instanceof Comment
                        ? rtrim((string) config('app.url'), '/').'/posts/'.$item->post_id.'#comment-'.$item->id
                        : null)),
            'media' => $media,
            'has_media' => $media !== [],
        ];
    }

    /**
     * Load a moderated item without the ModeratedContent global scope: the
     * console must see pending/flagged/rejected/removed rows, while normal
     * read paths keep the scope.
     */
    private function resolveItem(string $type, int|string $id): Post|Comment|Event|null
    {
        return match ($type) {
            Post::class => Post::withoutGlobalScope(Post::GLOBAL_SCOPE)->find($id),
            Comment::class => Comment::withoutGlobalScope(Comment::GLOBAL_SCOPE)->find($id),
            Event::class => Event::withoutGlobalScope(Event::GLOBAL_SCOPE)->find($id),
            default => null,
        };
    }

    private function excerpt(Post|Comment|Event|null $item): string
    {
        if ($item === null) {
            return '';
        }

        $text = match (true) {
            $item instanceof Event => trim($item->title.' — '.$item->moderatedText()),
            $item instanceof Post => (string) $item->content,
            default => (string) $item->body,
        };

        return Str::limit(trim($text), 220);
    }
}
