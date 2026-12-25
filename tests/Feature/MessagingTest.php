<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Friendship;
use App\Models\Message;
use App\Models\User;
use App\Notifications\MessageReceived;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MessagingTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $attrs = []): User
    {
        return User::factory()->create(['email_verified_at' => now(), 'is_active' => true] + $attrs);
    }

    public function test_sending_first_message_creates_conversation_notifies_recipient(): void
    {
        $me = $this->user();
        $them = $this->user();

        $res = $this->actingAs($me)->postJson('/messages/conversations', [
            'receiver_id' => $them->id,
            'body' => 'Hey there!',
        ])->assertOk();

        $cid = $res->json('conversation_id');
        $this->assertNotNull($res->json('message.id'));

        $conversation = Conversation::findOrFail($cid);
        $this->assertTrue($conversation->members()->whereKey($me->id)->exists());
        $this->assertTrue($conversation->members()->whereKey($them->id)->exists());
        $this->assertSame('Hey there!', $conversation->messages()->first()->body);
        $this->assertNotNull($conversation->fresh()->last_message_at);

        // one notification for the burst
        $this->assertSame(1, $them->notifications()->where('type', MessageReceived::class)->count());

        // second message while the first is unread → no second ping
        $this->actingAs($me)->postJson('/messages/'.$cid, ['body' => 'Still there?'])->assertOk();
        $this->assertSame(1, $them->notifications()->where('type', MessageReceived::class)->count());
        $this->assertSame(2, Message::count());
    }

    public function test_conversation_is_reused_between_the_same_pair(): void
    {
        $me = $this->user();
        $them = $this->user();

        $a = $this->actingAs($me)->postJson('/messages/conversations', ['receiver_id' => $them->id, 'body' => 'hi'])->json('conversation_id');
        $b = $this->actingAs($them)->postJson('/messages/conversations', ['receiver_id' => $me->id, 'body' => 'hello'])->json('conversation_id');

        $this->assertSame($a, $b);
        $this->assertSame(1, Conversation::count());
    }

    public function test_inbox_lists_conversations_sorted_with_unread_counts(): void
    {
        $me = $this->user();
        $old = $this->user(['name' => 'Old Contact']);
        $recent = $this->user(['name' => 'Recent Contact']);

        $cOld = Conversation::oneToOne($me, $old);
        $cOld->messages()->create(['conversation_id' => $cOld->id, 'sender_id' => $old->id, 'body' => 'yesterday', 'created_at' => now()->subDay()]);
        $cOld->forceFill(['last_message_at' => now()->subDay()])->save();

        $cNew = Conversation::oneToOne($me, $recent);
        $cNew->messages()->create(['conversation_id' => $cNew->id, 'sender_id' => $recent->id, 'body' => 'just now', 'created_at' => now()]);
        $cNew->forceFill(['last_message_at' => now()])->save();

        $resp = $this->actingAs($me)->get('/messages')->assertOk();
        $rows = $resp->viewData()['page']['props']['conversations']['data'];

        $this->assertSame([$cNew->id, $cOld->id], array_column($rows, 'id'));
        $this->assertSame(1, $rows[0]['unread_count']);
        $this->assertSame('just now', $rows[0]['last_message']);

        // search by other participant's name
        $this->actingAs($me)->get('/messages?q=recent')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Messages/Index')->has('conversations.data', 1));
    }

    public function test_opening_thread_marks_messages_read_and_updates_badges(): void
    {
        $me = $this->user();
        $them = $this->user();
        $cid = $this->actingAs($them)->postJson('/messages/conversations', ['receiver_id' => $me->id, 'body' => 'ping'])->json('conversation_id');

        $resp = $this->actingAs($me)->get('/messages/'.$cid)->assertOk();
        $resp->assertInertia(fn ($page) => $page
            ->component('Messages/Show')
            ->has('initialPage.data', 1)
            ->where('initialPage.data.0.read_at', fn ($v) => $v !== null));

        $this->assertNotNull(Message::firstWhere('body', 'ping')->read_at);
        $this->assertNotNull(Conversation::find($cid)->members()->whereKey($me->id)->first()->pivot->last_read_at);
    }

    public function test_non_members_cannot_read_or_send(): void
    {
        $me = $this->user();
        $them = $this->user();
        $stalker = $this->user();
        $cid = $this->actingAs($me)->postJson('/messages/conversations', ['receiver_id' => $them->id, 'body' => 'private'])->json('conversation_id');

        $this->actingAs($stalker)->get('/messages/'.$cid)->assertForbidden();
        $this->actingAs($stalker)->postJson('/messages/'.$cid, ['body' => 'intrude'])->assertForbidden();
        $this->actingAs($stalker)->patchJson('/messages/'.$cid.'/read')->assertForbidden();
    }

    public function test_history_paginates_older_messages(): void
    {
        $me = $this->user();
        $them = $this->user();
        $c = Conversation::oneToOne($me, $them);
        foreach (range(1, 35) as $i) {
            Message::create(['conversation_id' => $c->id, 'sender_id' => $me->id, 'body' => "msg-$i", 'created_at' => now()->addMinutes($i)]);
        }

        $first = $this->actingAs($me)->getJson('/messages/'.$c->id.'/history')->assertOk()->json();
        $this->assertCount(30, $first['data']);
        $this->assertTrue($first['has_more']);
        $this->assertSame('msg-35', $first['data'][29]['body']); // ascending order, newest last

        $second = $this->actingAs($me)->getJson('/messages/'.$c->id.'/history?before='.$first['oldest_id'])->assertOk()->json();
        $this->assertCount(5, $second['data']);
        $this->assertFalse($second['has_more']);
    }

    public function test_compose_route_finds_or_creates_and_redirects(): void
    {
        $me = $this->user();
        $them = $this->user();

        $this->actingAs($me)->get('/messages/new/'.$them->username)
            ->assertRedirect();

        $this->assertSame(1, Conversation::count());
        // second visit reuses
        $this->actingAs($me)->get('/messages/new/'.$them->username)->assertRedirect();
        $this->assertSame(1, Conversation::count());
    }

    public function test_blocked_users_cannot_be_messaged(): void
    {
        $me = $this->user();
        $them = $this->user();
        DB::table('blocked_users')->insert([
            'blocker_id' => $them->id, 'blocked_id' => $me->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($me)->postJson('/messages/conversations', ['receiver_id' => $them->id, 'body' => 'hi'])
            ->assertForbidden();
        $this->actingAs($me)->get('/messages/new/'.$them->username)->assertForbidden();
    }

    public function test_message_search_people_json(): void
    {
        $me = $this->user();
        $friend = $this->user(['name' => 'Zeta Friend', 'username' => 'zeta_f']);

        $res = $this->actingAs($me)->getJson('/messages/search?q=zeta')->assertOk()->json('data');
        $this->assertCount(1, $res);
        $this->assertSame('zeta_f', $res[0]['username']);
        $this->assertArrayHasKey('online', $res[0]);
    }

    public function test_read_endpoint_marks_incoming_only(): void
    {
        $me = $this->user();
        $them = $this->user();
        $c = Conversation::oneToOne($me, $them);
        $mine = Message::create(['conversation_id' => $c->id, 'sender_id' => $me->id, 'body' => 'mine']);
        $theirs = Message::create(['conversation_id' => $c->id, 'sender_id' => $them->id, 'body' => 'theirs']);

        $this->actingAs($me)->patchJson('/messages/'.$c->id.'/read')->assertOk()->assertJson(['marked' => 1]);

        $this->assertNull($mine->fresh()->read_at);
        $this->assertNotNull($theirs->fresh()->read_at);
    }

    /* ---------------- TASK-124: presence ---------------- */

    public function test_activity_touches_last_seen_and_online_flag(): void
    {
        $me = $this->user(['last_seen_at' => now()->subHour()]);
        $ghost = $this->user(['last_seen_at' => now()->subDay()]);

        $this->assertFalse($me->is_online);
        $this->actingAs($me)->get('/feed')->assertOk();
        $this->assertTrue($me->fresh()->is_online);

        // online flag surfaces through PersonResource (friends page).
        // TASK-155 note: real friendship writes go through FriendService, which flushes
        // zocial:friends:* automatically; this test seeds the row directly, so flush manually.
        Friendship::create(['sender_id' => $me->id, 'receiver_id' => $ghost->id, 'status' => 'accepted', 'accepted_at' => now()]);
        \Illuminate\Support\Facades\Cache::forget("zocial:friends:{$me->id}");
        $rows = $this->actingAs($me)->get('/friends')->assertOk()->viewData()['page']['props']['friends']['data'];
        $this->assertFalse($rows[0]['online']);
    }
}
