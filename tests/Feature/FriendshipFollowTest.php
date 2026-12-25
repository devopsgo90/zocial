<?php

namespace Tests\Feature;

use App\Models\Friendship;
use App\Models\Post;
use App\Models\User;
use App\Notifications\FriendRequestAccepted;
use App\Notifications\FriendRequestReceived;
use App\Notifications\NewFollower;
use App\Services\FriendService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FriendshipFollowTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $attrs = []): User
    {
        return User::factory()->create(['email_verified_at' => now(), 'is_active' => true] + $attrs);
    }

    /* ---------------- TASK-104: send ---------------- */

    public function test_sending_friend_request_creates_pending_row_and_notifies_receiver(): void
    {
        $me = $this->user();
        $them = $this->user();

        $this->actingAs($me)->postJson('/friends/requests', ['receiver_id' => $them->id])
            ->assertOk()->assertJson(['status' => 'created']);

        $this->assertDatabaseHas('friendships', [
            'sender_id' => $me->id, 'receiver_id' => $them->id, 'status' => 'pending',
        ]);
        $this->assertSame(1, $them->notifications()->where('type', FriendRequestReceived::class)->count());
        $this->assertSame(0, $me->notifications()->count());
    }

    public function test_cannot_request_self_or_duplicate(): void
    {
        $me = $this->user();
        $them = $this->user();

        $this->actingAs($me)->postJson('/friends/requests', ['receiver_id' => $me->id])
            ->assertStatus(422);

        $this->actingAs($me)->postJson('/friends/requests', ['receiver_id' => $them->id])->assertOk();

        $r = $this->actingAs($me)->postJson('/friends/requests', ['receiver_id' => $them->id]);
        $r->assertOk()->assertJson(['status' => 'already_sent']);
        $this->assertSame(1, Friendship::count());
        $this->assertSame(1, $them->notifications()->count()); // no duplicate ping
    }

    /* ---------------- TASK-105: accept / reject ---------------- */

    public function test_accept_makes_friends_mutual_followers_and_notifies_sender(): void
    {
        $me = $this->user();
        $sender = $this->user();
        $f = Friendship::create(['sender_id' => $sender->id, 'receiver_id' => $me->id, 'status' => 'pending']);

        $this->actingAs($me)->patchJson('/friends/requests/'.$f->id, ['action' => 'accept'])
            ->assertOk()->assertJson(['status' => 'accept']);

        $this->assertSame('accepted', $f->fresh()->status);
        $this->assertNotNull($f->fresh()->accepted_at);
        $this->assertTrue($me->isFriendsWith($sender));

        // mutual followers both ways
        $this->assertTrue($me->following()->whereKey($sender->id)->exists());
        $this->assertTrue($sender->following()->whereKey($me->id)->exists());

        // sender's pending ping is gone, accept ping arrived
        $this->assertSame(0, $sender->notifications()->where('type', FriendRequestReceived::class)->count());
        $this->assertSame(1, $sender->notifications()->where('type', FriendRequestAccepted::class)->count());
    }

    public function test_only_receiver_can_accept(): void
    {
        $me = $this->user();
        $sender = $this->user();
        $intruder = $this->user();
        $f = Friendship::create(['sender_id' => $sender->id, 'receiver_id' => $me->id, 'status' => 'pending']);

        $this->actingAs($intruder)->patchJson('/friends/requests/'.$f->id, ['action' => 'accept'])->assertForbidden();
        $this->actingAs($sender)->patchJson('/friends/requests/'.$f->id, ['action' => 'accept'])->assertForbidden();
    }

    public function test_reject_clears_sender_notification(): void
    {
        $me = $this->user();
        $sender = $this->user();
        $f = Friendship::create(['sender_id' => $sender->id, 'receiver_id' => $me->id, 'status' => 'pending']);

        $this->actingAs($me)->patchJson('/friends/requests/'.$f->id, ['action' => 'reject'])->assertOk();

        $this->assertSame('rejected', $f->fresh()->status);
        $this->assertSame(0, $sender->notifications()->where('type', FriendRequestReceived::class)->count());
    }

    /* ---------------- TASK-106: cancel ---------------- */

    public function test_canceling_sent_request_deletes_row_and_receiver_notification(): void
    {
        $me = $this->user();
        $them = $this->user();
        $this->actingAs($me)->postJson('/friends/requests', ['receiver_id' => $them->id])->assertOk();
        $f = Friendship::firstWhere('sender_id', $me->id);

        $this->actingAs($me)->deleteJson('/friends/requests/'.$f->id)->assertOk();

        $this->assertDatabaseMissing('friendships', ['id' => $f->id]);
        $this->assertSame(0, $them->notifications()->count());
    }

    /* ---------------- TASK-107: unfriend ---------------- */

    public function test_unfriend_removes_record_both_directions(): void
    {
        $me = $this->user();
        $friend = $this->user();
        app(FriendService::class)->accept($me, Friendship::create([
            'sender_id' => $friend->id, 'receiver_id' => $me->id, 'status' => 'pending',
        ]));

        $this->actingAs($me)->deleteJson('/friends/'.$friend->username)->assertOk();

        $this->assertSame(0, Friendship::query()->where('status', 'accepted')->count());
        $this->assertFalse($me->fresh()->isFriendsWith($friend));
    }

    /* ---------------- TASK-108/109 pages ---------------- */

    public function test_friends_page_lists_friends_with_mutual_counts(): void
    {
        $me = $this->user();
        $f1 = $this->user(['name' => 'Alpha One', 'username' => 'alpha_one']);
        $f2 = $this->user(['name' => 'Bravo Two', 'username' => 'bravo_two']);
        foreach ([$f1, $f2] as $friend) {
            Friendship::create(['sender_id' => $me->id, 'receiver_id' => $friend->id, 'status' => 'accepted', 'accepted_at' => now()]);
        }
        // f1 and f2 are also friends with each other -> each shows 1 mutual (f2 / f1)
        Friendship::create(['sender_id' => $f1->id, 'receiver_id' => $f2->id, 'status' => 'accepted', 'accepted_at' => now()]);

        $resp = $this->actingAs($me)->get('/friends');
        $resp->assertOk()->assertInertia(fn ($page) => $page->component('Friends/Index'));
        $data = $resp->viewData()['page']['props']['friends']['data'] ?? [];
        $this->assertEqualsCanonicalizing([$f1->username, $f2->username], array_column($data, 'username'), json_encode($data));
        $this->assertSame([1, 1], array_column($data, 'mutual_count'));
        $this->assertSame(2, $resp->viewData()['page']['props']['friends']['total']);

        // search filter (matches name or username, case-insensitive)
        $this->actingAs($me)->get('/friends?q='.$f1->username)->assertOk()
            ->assertInertia(fn ($page) => $page->has('friends.data', 1));
    }

    public function test_friend_requests_page_splits_received_and_sent(): void
    {
        $me = $this->user();
        $incoming = $this->user();
        $outgoing = $this->user();
        Friendship::create(['sender_id' => $incoming->id, 'receiver_id' => $me->id, 'status' => 'pending']);
        Friendship::create(['sender_id' => $me->id, 'receiver_id' => $outgoing->id, 'status' => 'pending']);

        $this->actingAs($me)->get('/friend-requests')->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Friends/Requests')
                ->has('received', 1)
                ->has('sent', 1)
                ->where('received.0.username', $incoming->username)
                ->where('received.0.friend_status', 'pending_received')
                ->where('sent.0.username', $outgoing->username)
                ->where('sent.0.friend_status', 'pending_sent')
            );
    }

    /* ---------------- TASK-110: follow ---------------- */

    public function test_follow_and_unfollow_update_counts_and_notify(): void
    {
        $me = $this->user();
        $star = $this->user();

        $this->actingAs($me)->postJson('/users/'.$star->username.'/follow')
            ->assertOk()->assertJson(['is_following' => true, 'followers_count' => 1]);
        $this->assertSame(1, $star->notifications()->where('type', NewFollower::class)->count());

        // idempotent
        $this->actingAs($me)->postJson('/users/'.$star->username.'/follow')->assertOk();
        $this->assertSame(1, DB::table('followers')->count());
        $this->assertSame(1, $star->notifications()->count());

        $this->actingAs($me)->deleteJson('/users/'.$star->username.'/follow')
            ->assertOk()->assertJson(['is_following' => false, 'followers_count' => 0]);
        $this->assertSame(0, DB::table('followers')->count());
    }

    public function test_cannot_follow_self_and_blocks_stop_follow_and_requests(): void
    {
        $me = $this->user();
        $this->actingAs($me)->postJson('/users/'.$me->username.'/follow')->assertForbidden();

        $blocker = $this->user();
        DB::table('blocked_users')->insert([
            'blocker_id' => $blocker->id, 'blocked_id' => $me->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($me)->postJson('/users/'.$blocker->username.'/follow')->assertForbidden();
        $this->actingAs($me)->postJson('/friends/requests', ['receiver_id' => $blocker->id])
            ->assertStatus(422)->assertJson(['status' => 'invalid']);
    }

    public function test_followed_user_posts_appear_in_feed(): void
    {
        $me = $this->user();
        $star = $this->user();
        $post = Post::factory()->for($star, 'user')->create(['visibility' => 'public', 'content' => 'FOLLOWED']);
        $this->actingAs($me)->postJson('/users/'.$star->username.'/follow')->assertOk();

        $this->actingAs($me)->get('/feed')->assertOk()
            ->assertInertia(fn ($page) => $page->where('posts.data.0.content', 'FOLLOWED'));

        $post->delete();
    }

    /* ---------------- TASK-111: connections pages ---------------- */

    public function test_connections_pages_list_followers_and_following(): void
    {
        $me = $this->user();
        $fan = $this->user();
        $this->actingAs($fan)->postJson('/users/'.$me->username.'/follow')->assertOk();

        $this->actingAs($me)->get('/u/'.$me->username.'/followers')->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Profile/Connections')
                ->where('tab', 'followers')
                ->has('users.data', 1)
                ->where('counts.followers', 1)
            );

        $this->actingAs($me)->get('/u/'.$me->username.'/following')->assertOk()
            ->assertInertia(fn ($page) => $page->has('users.data', 0));
    }

    /* ---------------- TASK-112: suggestions ---------------- */

    public function test_suggestions_rank_friends_of_friends_and_exclude_non_candidates(): void
    {
        $me = $this->user();
        $svc = app(FriendService::class);

        $f1 = $this->user();
        $candidate = $this->user();       // friend of f1 => suggestion (1 mutual)
        $existingFriend = $this->user();  // already friend => excluded
        $blocked = $this->user();         // blocked by me => excluded

        foreach ([$f1, $existingFriend] as $friend) {
            Friendship::create(['sender_id' => $me->id, 'receiver_id' => $friend->id, 'status' => 'accepted', 'accepted_at' => now()]);
        }
        Friendship::create(['sender_id' => $f1->id, 'receiver_id' => $candidate->id, 'status' => 'accepted', 'accepted_at' => now()]);
        DB::table('blocked_users')->insert([
            'blocker_id' => $me->id, 'blocked_id' => $blocked->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $res = $this->actingAs($me)->getJson('/suggestions')->assertOk()->json('data');
        $ids = array_column($res, 'id');

        $this->assertContains($candidate->id, $ids);
        $this->assertNotContains($existingFriend->id, $ids);
        $this->assertNotContains($blocked->id, $ids);
        $this->assertNotContains($me->id, $ids);

        $candidateRow = collect($res)->firstWhere('id', $candidate->id);
        $this->assertNotNull($candidateRow, json_encode($res));
        $this->assertGreaterThanOrEqual(1, $candidateRow['mutual_count'], json_encode($res));
    }

    /* ---------------- TASK-113: mutual display on profile ---------------- */

    public function test_profile_exposes_mutual_friends(): void
    {
        $me = $this->user();
        $them = $this->user();
        $shared = $this->user();
        foreach ([[$me, $them], [$me, $shared], [$them, $shared]] as [$a, $b]) {
            Friendship::create(['sender_id' => $a->id, 'receiver_id' => $b->id, 'status' => 'accepted', 'accepted_at' => now()]);
        }

        $this->actingAs($me)->get('/u/'.$them->username)->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('profileUser.mutual_friends_count', 1)
                ->where('profileUser.friend_status', 'friends')
                ->has('profileUser.mutual_friends', 1)
                ->where('profileUser.mutual_friends.0.username', $shared->username)
            );
    }

    public function test_profile_reports_pending_request_states(): void
    {
        $me = $this->user();
        $them = $this->user();
        Friendship::create(['sender_id' => $me->id, 'receiver_id' => $them->id, 'status' => 'pending']);

        $this->actingAs($me)->get('/u/'.$them->username)->assertOk()
            ->assertInertia(fn ($page) => $page->where('profileUser.friend_status', 'pending_sent'));

        $other = $this->user();
        Friendship::create(['sender_id' => $other->id, 'receiver_id' => $me->id, 'status' => 'pending']);
        $this->actingAs($me)->get('/u/'.$other->username)->assertOk()
            ->assertInertia(fn ($page) => $page->where('profileUser.friend_status', 'pending_received'));
    }

    /* ---------------- service unit checks (TASK-103) ---------------- */

    public function test_service_are_friends_and_mutual_helpers(): void
    {
        $svc = app(FriendService::class);
        $a = $this->user();
        $b = $this->user();
        $c = $this->user();

        $this->assertFalse($svc->areFriends($a, $b));
        $r = $svc->send($a, $b);
        $this->assertSame('created', $r['status']);
        $this->assertFalse($svc->areFriends($a, $b)); // still pending
        $r['friendship']->forceFill(['status' => 'accepted', 'accepted_at' => now()])->save();

        Friendship::create(['sender_id' => $a->id, 'receiver_id' => $c->id, 'status' => 'accepted', 'accepted_at' => now()]);
        Friendship::create(['sender_id' => $b->id, 'receiver_id' => $c->id, 'status' => 'accepted', 'accepted_at' => now()]);

        $this->assertTrue($svc->areFriends($a, $b));
        $this->assertSame([$c->id], $svc->mutualFriendIds($a, $b));
        $this->assertSame([$b->id => 1], $svc->mutualCounts($a, [$b->id]));
    }
}
