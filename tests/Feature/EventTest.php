<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Friendship;
use App\Models\Group;
use App\Models\User;
use App\Services\ModerationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * S2 (TASK-276..279): events model, CRUD, RSVP and moderation integration.
 */
class EventTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        config(['moderation.external.enabled' => false, 'moderation.image.enabled' => false]);
    }

    private function user(?string $username = null): User
    {
        return User::factory()->create(['email_verified_at' => now()] + ($username ? ['username' => $username] : []));
    }

    private function event(User $creator, array $attrs = []): Event
    {
        $event = new Event(array_merge([
            'title' => 'Weekend hike',
            'description' => 'Easy trail, bring water',
            'location' => 'North park',
            'starts_at' => now()->addDays(3),
            'ends_at' => now()->addDays(3)->addHours(4),
            'visibility' => 'public',
        ], $attrs));
        $event->user_id = $creator->id;
        $event->save();
        app(ModerationService::class)->submit($event);
        $event->refresh();

        return $event;
    }

    public function test_creator_can_publish_and_slug_is_unique_and_stable(): void
    {
        $me = $this->user();

        $res = $this->actingAs($me)->post('/events', [
            'title' => 'Board game night',
            'description' => 'Catan + tickets',
            'location' => 'My flat',
            'starts_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'visibility' => 'public',
        ]);

        $event = Event::firstWhere('title', 'Board game night');
        $this->assertNotNull($event);
        $res->assertRedirect(route('events.show', $event, false));
        $this->assertSame('board-game-night', $event->slug);
        $this->assertSame(Event::MODERATION_APPROVED, $event->moderation_status);

        // Same title → different slug, no collision.
        $this->actingAs($me)->post('/events', [
            'title' => 'Board game night',
            'starts_at' => now()->addDays(9)->format('Y-m-d\TH:i'),
            'visibility' => 'public',
        ]);
        $this->assertSame(2, Event::count());
        $this->assertNotSame(
            Event::orderBy('id')->value('slug'),
            Event::orderBy('id')->pluck('slug')[1],
        );
    }

    public function test_validation_covers_required_and_time_consistency(): void
    {
        $me = $this->user();

        $this->actingAs($me)->postJson('/events', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['title', 'starts_at', 'visibility']);

        $this->actingAs($me)->postJson('/events', [
            'title' => 'Bad times',
            'starts_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'ends_at' => now()->format('Y-m-d\TH:i'),
            'visibility' => 'public',
        ])->assertStatus(422)->assertJsonValidationErrors('ends_at');
    }

    public function test_visibility_matrix(): void
    {
        $owner = $this->user('host');
        $friend = $this->user('friend');
        $stranger = $this->user('stranger');
        Friendship::create([
            'sender_id' => $owner->id,
            'receiver_id' => $friend->id,
            'status' => Friendship::STATUS_ACCEPTED,
            'accepted_at' => now(),
        ]);

        $friendsEvent = $this->event($owner, ['title' => 'Friends BBQ', 'visibility' => 'friends']);
        $privateEvent = $this->event($owner, ['title' => 'Private meeting', 'visibility' => 'private']);
        $publicEvent = $this->event($owner, ['title' => 'Open day', 'visibility' => 'public']);

        $this->actingAs($friend)->get("/events/{$friendsEvent->slug}")->assertOk();
        $this->actingAs($stranger)->get("/events/{$friendsEvent->slug}")->assertForbidden();
        $this->actingAs($stranger)->get("/events/{$privateEvent->slug}")->assertForbidden();
        $this->actingAs($owner)->get("/events/{$privateEvent->slug}")->assertOk();
        $this->actingAs($stranger)->get("/events/{$publicEvent->slug}")->assertOk();

        // The list hides what the viewer may not see.
        $body = (string) $this->actingAs($stranger)->get('/events')->getContent();
        $this->assertStringNotContainsString('Friends BBQ', $body);
        $this->assertStringNotContainsString('Private meeting', $body);
        $this->assertStringContainsString('Open day', $body);
    }

    public function test_group_event_requires_membership_and_follows_group_privacy(): void
    {
        $host = $this->user('grouphost');
        $outsider = $this->user('outsider');

        $private = Group::create(['name' => 'Climbers', 'slug' => 'climbers', 'privacy' => Group::PRIVACY_PRIVATE, 'creator_id' => $host->id]);
        $private->members()->attach($host->id, ['role' => Group::ROLE_OWNER, 'status' => 'approved']);

        $this->actingAs($outsider)->post('/events', [
            'title' => 'Infiltration',
            'starts_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'visibility' => 'public',
            'group_id' => $private->id,
        ])->assertForbidden();
        $this->assertSame(0, Event::count());

        $this->actingAs($host)->post('/events', [
            'title' => 'Crag day',
            'starts_at' => now()->addDays(4)->format('Y-m-d\TH:i'),
            'visibility' => 'public',
            'group_id' => $private->id,
        ])->assertRedirect();

        $event = Event::firstWhere('title', 'Crag day');
        $this->assertSame($private->id, $event->group_id);
        $this->actingAs($outsider)->get("/events/{$event->slug}")->assertForbidden();
        $this->actingAs($host)->get("/events/{$event->slug}")->assertOk();
    }

    public function test_rsvp_set_change_and_clear(): void
    {
        $host = $this->user('rhost');
        $member = $this->user('rmember');
        $event = $this->event($host);

        $this->actingAs($member)->postJson("/events/{$event->slug}/rsvp", ['response' => 'going'])
            ->assertOk()->assertJson(['response' => 'going', 'going' => 1, 'interested' => 0]);

        // Re-post the same value: idempotent.
        $this->actingAs($member)->postJson("/events/{$event->slug}/rsvp", ['response' => 'going'])
            ->assertOk()->assertJson(['going' => 1]);

        $this->actingAs($member)->postJson("/events/{$event->slug}/rsvp", ['response' => 'interested'])
            ->assertOk()->assertJson(['response' => 'interested', 'going' => 0, 'interested' => 1]);

        $this->actingAs($member)->postJson("/events/{$event->slug}/rsvp", ['response' => 'none'])
            ->assertOk()->assertJson(['response' => null, 'interested' => 0]);
        $this->assertSame(0, $event->attendees()->count());

        $this->actingAs($member)->postJson("/events/{$event->slug}/rsvp", ['response' => 'maybe'])->assertStatus(422);
    }

    public function test_edit_resubmits_through_moderation_and_can_hide_the_event(): void
    {
        $host = $this->user('ehost');
        $event = $this->event($host, ['title' => 'Clean title']);

        $this->assertSame(Event::MODERATION_APPROVED, $event->moderation_status);

        $this->actingAs($host)->patch("/events/{$event->slug}", [
            'title' => 'Clean title',
            'starts_at' => $event->starts_at->format('Y-m-d\TH:i'),
            'visibility' => 'public',
            'description' => 'I want to kill you',
        ])->assertRedirect();

        $this->assertSame(Event::MODERATION_FLAGGED, $event->refresh()->moderation_status);
        // Hidden by the shared scope: indistinguishable from nonexistent (404,
        // same doctrine as posts), while visible-but-forbidden stays 403.
        $this->actingAs($this->user('reader'))->get("/events/{$event->slug}")->assertNotFound();
    }

    public function test_stranger_cannot_edit_or_delete(): void
    {
        $host = $this->user('dhost');
        $event = $this->event($host);
        $stranger = $this->user('dstanger');

        $this->actingAs($stranger)->patch("/events/{$event->slug}", [
            'title' => 'Hijacked',
            'starts_at' => now()->format('Y-m-d\TH:i'),
            'visibility' => 'public',
        ])->assertForbidden();
        $this->assertDatabaseHas('events', ['id' => $event->id, 'title' => 'Weekend hike']);

        $this->actingAs($stranger)->deleteJson("/events/{$event->slug}")->assertForbidden();
        $this->assertNotNull(Event::find($event->id));

        $this->actingAs($host)->delete("/events/{$event->slug}")->assertRedirect('/events');
        $this->assertSoftDeleted('events', ['id' => $event->id]);
    }

    public function test_guests_are_redirected_from_event_pages(): void
    {
        $this->get('/events')->assertRedirect('/auth/login');
        $this->get('/events/create')->assertRedirect('/auth/login');
        $this->post('/events', [])->assertRedirect('/auth/login');
    }
}
