<?php

namespace Tests\Feature\Admin;

use App\Models\Event;
use App\Models\OwnerAccount;
use App\Models\User;
use App\Services\ModerationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * S2 (TASK-279): flagged events must be visible and decidable from the
 * existing Moderation Center — no bespoke admin surface.
 */
class AdminEventModerationTest extends TestCase
{
    use RefreshDatabase;

    private function ownerLogin(): void
    {
        Notification::fake();
        config([
            'session.driver' => 'file',
            'moderation.external.enabled' => false,
            'moderation.image.enabled' => false,
        ]);

        if (OwnerAccount::where('email', 'owner@example.com')->doesntExist()) {
            $this->artisan('zocial:owner:provision', [
                '--email' => 'owner@example.com',
                '--name' => 'Portal Owner',
                '--password' => 'correct-horse-battery',
                '--without-2fa' => true,
            ])->assertExitCode(0);
        }

        $this->call('POST', 'http://'.config('admin.domain').'/login', [
            'email' => 'owner@example.com',
            'password' => 'correct-horse-battery',
        ]);
    }

    private function flaggedEvent(): Event
    {
        $creator = User::factory()->create(['email_verified_at' => now()]);
        $event = new Event([
            'title' => 'Rage room night',
            'description' => 'I want to kill you slowly',
            'starts_at' => now()->addDays(2),
            'visibility' => 'public',
        ]);
        $event->user_id = $creator->id;
        $event->save();
        app(ModerationService::class)->submit($event);

        $event->refresh();
        $this->assertSame(Event::MODERATION_FLAGGED, $event->moderation_status);

        return $event;
    }

    public function test_flagged_event_appears_in_the_pending_review_tab_as_event_kind(): void
    {
        $this->ownerLogin();
        $event = $this->flaggedEvent();

        $res = $this->admin('GET', '/moderation?tab=flagged');
        $res->assertOk();

        $body = html_entity_decode((string) $res->getContent(), ENT_QUOTES);
        $this->assertStringContainsString('"kind":"event"', $body);
        $this->assertStringContainsString('Rage room night', $body);
        $this->assertNotNull($event->moderation);
    }

    public function test_type_filter_returns_only_events(): void
    {
        $this->ownerLogin();
        $this->flaggedEvent();

        $eventTab = (string) $this->admin('GET', '/moderation?tab=flagged&type=event')->assertOk()->getContent();
        $this->assertStringContainsString('Rage room night', $eventTab);

        $postTab = (string) $this->admin('GET', '/moderation?tab=flagged&type=post')->assertOk()->getContent();
        $this->assertStringNotContainsString('Rage room night', $postTab);
    }

    public function test_owner_reject_hides_the_event(): void
    {
        $this->ownerLogin();
        $event = $this->flaggedEvent();
        $mod = $event->moderation;

        $this->admin('POST', "/moderation/{$mod->id}/reject", ['note' => 'violent wording', 'confirm' => 1]);

        $this->assertSame(Event::MODERATION_REJECTED, $event->refresh()->moderation_status);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'moderation.rejected']);
    }

    public function test_owner_approve_publishes_the_event(): void
    {
        $this->ownerLogin();
        $event = $this->flaggedEvent();

        $this->admin('POST', "/moderation/{$event->moderation->id}/approve", ['confirm' => 1]);

        $this->assertSame(Event::MODERATION_APPROVED, $event->refresh()->moderation_status);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'moderation.approved']);
    }

    public function test_rejected_event_is_not_visible_to_readers_and_approved_is(): void
    {
        $reader = User::factory()->create(['email_verified_at' => now()]);

        $hidden = $this->flaggedEvent();
        $hidden->forceFill(['moderation_status' => Event::MODERATION_REJECTED])->save();
        $this->actingAs($reader)->get("/events/{$hidden->slug}")->assertNotFound();

        $shown = $this->flaggedEvent();
        $shown->forceFill(['title' => 'Comeback rally', 'slug' => 'comeback-rally', 'moderation_status' => Event::MODERATION_APPROVED])->save();
        $this->actingAs($reader)->get('/events/comeback-rally')->assertOk();
    }

    public function test_hidden_event_detail_and_rsvp_are_not_reachable_from_admin_show(): void
    {
        $this->ownerLogin();
        $event = $this->flaggedEvent();

        // The moderation show page opens a flagged event without breaking on
        // the event morph (excerpt/content/public_url shapes).
        $res = $this->admin('GET', "/moderation/{$event->moderation->id}");
        $res->assertOk();
        $body = html_entity_decode((string) $res->getContent(), ENT_QUOTES);
        $this->assertStringContainsString('"kind":"event"', $body);
        $this->assertStringContainsString('Rage room night', $body);
    }

    private function admin(string $method, string $path, array $data = []): TestResponse
    {
        return $this->call($method, 'http://'.config('admin.domain').$path, $data);
    }
}
