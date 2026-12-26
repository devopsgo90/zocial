<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Group;
use App\Models\User;
use App\Services\ModerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S2 (TASK-277/278): the events surface. List, create, detail, RSVP.
 *
 * Created events enter the standard moderation pipeline (title + description
 * + location analysed; safe publishes silently per owner policy, sensitive
 * flags + notifies). Edits resubmit. Reads honour the shared visibility
 * gate twice: visibleTo scopes the queries and the policy guards the detail.
 */
class EventController extends Controller
{
    public function __construct(private readonly ModerationService $moderation) {}

    public function index(Request $request): Response
    {
        $user = $request->user();

        $upcoming = Event::query()
            ->visibleTo($user)
            ->with(['user', 'group:id,name,slug', 'attendees' => fn ($q) => $q->limit(8)])
            ->where('starts_at', '>=', now())
            ->orderBy('starts_at')
            ->limit(50)
            ->get()
            ->groupBy(fn (Event $e): string => $e->dayKey());

        $past = Event::query()
            ->visibleTo($user)
            ->with(['user', 'group:id,name,slug'])
            ->where('starts_at', '<', now())
            ->orderByDesc('starts_at')
            ->limit(20)
            ->get();

        return Inertia::render('Events/Index', [
            'title' => 'Events',
            'upcoming' => $this->cardList($upcoming->flatten()),
            'past' => $this->cardList($past),
            'groups' => $user
                ? Group::query()->where('privacy', Group::PRIVACY_PUBLIC)
                    ->orWhereIn('id', $user->groups()->select('groups.id'))
                    ->orderBy('name')->get(['id', 'name', 'slug'])
                : [],
            'canCreate' => $user !== null,
        ]);
    }

    public function create(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Events/Create', [
            'title' => 'Create event',
            'groups' => $user->groups()->get(['groups.id', 'groups.name', 'groups.slug']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateEvent($request);
        $user = $request->user();

        $group = isset($data['group_id']) ? Group::find($data['group_id']) : null;
        $this->authorize('create', [Event::class, $group]);

        $event = new Event($data);
        $event->user_id = $user->id;
        $event->save();

        $this->moderation->submit($event);

        return redirect()
            ->route('events.show', $event)
            ->with('success', $event->moderation_status === Event::MODERATION_APPROVED
                ? 'Your event is live.'
                : 'Your event was submitted and will appear once reviewed.');
    }

    public function show(Request $request, Event $event): Response
    {
        $user = $request->user();
        $this->authorize('view', $event);

        $attendees = $event->attendees()->orderBy('event_attendees.response')->orderBy('name')->limit(60)->get(['users.id', 'users.name', 'users.username', 'users.avatar_path', 'event_attendees.response']);
        $mine = $user ? $event->attendees()->whereKey($user->id)->first() : null;

        return Inertia::render('Events/Show', [
            'title' => $event->title,
            'event' => $this->detailPayload($event, $user),
            'attending' => $mine?->pivot->response,
            'attendeeCounts' => [
                'going' => $event->attendees()->wherePivot('response', Event::RSVP_GOING)->count(),
                'interested' => $event->attendees()->wherePivot('response', Event::RSVP_INTERESTED)->count(),
            ],
            'attendees' => $attendees->map(fn (User $a): array => [
                'id' => $a->id,
                'name' => $a->name,
                'username' => $a->username,
                'avatar_url' => $a->avatar_path ? route('media.show', $a->avatar_path) : null,
                'response' => $a->pivot->response,
            ])->all(),
            'canManage' => $user !== null && ($user->id === $event->user_id || ($event->group_id !== null && in_array($event->group?->roleFor($user), [Group::ROLE_OWNER, Group::ROLE_ADMIN, Group::ROLE_MODERATOR], true))),
        ]);
    }

    public function edit(Request $request, Event $event): Response
    {
        $this->authorize('update', $event);

        return Inertia::render('Events/Edit', [
            'title' => 'Edit event',
            'event' => $this->formPayload($event),
            'groups' => $request->user()->groups()->get(['groups.id', 'groups.name', 'groups.slug']),
        ]);
    }

    public function update(Request $request, Event $event): RedirectResponse
    {
        $this->authorize('update', $event);
        $data = $this->validateEvent($request);

        $event->fill($data)->save();
        $this->moderation->resubmit($event);

        return redirect()->route('events.show', $event)->with('success', 'Event updated.');
    }

    public function destroy(Request $request, Event $event): RedirectResponse
    {
        $this->authorize('delete', $event);

        $event->delete();

        return redirect()->route('events.index')->with('success', 'Event deleted.');
    }

    /** TASK-278: set (not toggle) — none removes the response. Idempotent. */
    public function rsvp(Request $request, Event $event): JsonResponse|RedirectResponse
    {
        $this->authorize('rsvp', $event);
        $data = $request->validate(['response' => ['required', Rule::in([Event::RSVP_GOING, Event::RSVP_INTERESTED, 'none'])]]);
        $user = $request->user();

        if ($data['response'] === 'none') {
            $event->attendees()->detach($user->id);
        } else {
            $event->attendees()->syncWithoutDetaching([
                $user->id => ['response' => $data['response']],
            ]);
        }

        $counts = [
            'going' => $event->attendees()->wherePivot('response', Event::RSVP_GOING)->count(),
            'interested' => $event->attendees()->wherePivot('response', Event::RSVP_INTERESTED)->count(),
        ];

        if ($request->expectsJson()) {
            return response()->json(['response' => $data['response'] === 'none' ? null : $data['response']] + $counts);
        }

        return back();
    }

    private function validateEvent(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:140'],
            'description' => ['nullable', 'string', 'max:5000'],
            'location' => ['nullable', 'string', 'max:255'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'visibility' => ['required', Rule::in([Event::VISIBILITY_PUBLIC, Event::VISIBILITY_FRIENDS, Event::VISIBILITY_PRIVATE])],
            'group_id' => ['nullable', 'integer', 'exists:groups,id'],
        ]);
    }

    /** Shared card shape for index lists (already flattened collections). */
    private function cardList(iterable $events): array
    {
        $out = [];

        foreach ($events as $event) {
            $out[] = $this->cardPayload($event);
        }

        return $out;
    }

    private function cardPayload(Event $event): array
    {
        return [
            'id' => $event->id,
            'slug' => $event->slug,
            'title' => $event->title,
            'starts_at' => $event->starts_at->toIso8601String(),
            'ends_at' => $event->ends_at?->toIso8601String(),
            'date_label' => $event->starts_at->format('D, j M'),
            'time_label' => $event->starts_at->format('H:i'),
            'location' => $event->location,
            'visibility' => $event->visibility,
            'is_group_event' => $event->group_id !== null,
            'group' => $event->group ? ['name' => $event->group->name, 'slug' => $event->group->slug] : null,
            'creator' => [
                'id' => $event->user->id,
                'name' => $event->user->name,
                'username' => $event->user->username,
                'avatar_url' => $event->user->avatar_path ? route('media.show', $event->user->avatar_path) : null,
            ],
            'attendees' => $event->relationLoaded('attendees')
                ? $event->attendees->map(fn (User $a): array => ['id' => $a->id, 'name' => $a->name, 'avatar_url' => $a->avatar_path ? route('media.show', $a->avatar_path) : null])->values()->all()
                : [],
            'going_count' => $event->attendees()->wherePivot('response', Event::RSVP_GOING)->count(),
        ];
    }

    private function detailPayload(Event $event, ?User $user): array
    {
        return $this->formPayload($event) + [
            'description' => $event->description,
            'is_own' => $user !== null && $user->id === $event->user_id,
            'ongoing' => $event->isOngoing(),
            'past' => $event->starts_at < now(),
            'moderation' => $user !== null && $user->id === $event->user_id && $event->moderation_status !== Event::MODERATION_APPROVED
                ? ['status' => $event->moderation_status]
                : null,
        ];
    }

    private function formPayload(Event $event): array
    {
        return [
            'id' => $event->id,
            'slug' => $event->slug,
            'title' => $event->title,
            'description' => $event->description,
            'location' => $event->location,
            'starts_at' => $event->starts_at->format('Y-m-d\TH:i'),
            'ends_at' => $event->ends_at?->format('Y-m-d\TH:i'),
            'visibility' => $event->visibility,
            'group_id' => $event->group_id,
        ];
    }
}
