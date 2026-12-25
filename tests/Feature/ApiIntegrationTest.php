<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Conversation;
use App\Models\Friendship;
use App\Models\Group;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-170: JSON endpoint integration coverage — status codes, response
 * structure, pagination format and the error envelope every client parses.
 */
class ApiIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        return User::factory()->create(['email_verified_at' => now()]);
    }

    /** notifications.id is a uuid column without a server default. */
    private function notif(User $to, array $data, ?\DateTime $at = null): \Illuminate\Notifications\DatabaseNotification
    {
        $n = $to->notifications()->create([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'type' => 'App\\Notifications\\PostLiked',
            'data' => $data,
        ]);
        if ($at !== null) {
            $n->created_at = $at;
            $n->save();
        }

        return $n;
    }

    /* ---------------- framework / error surface ---------------- */

    public function test_health_probe_returns_200(): void
    {
        $this->get('/up')->assertStatus(200);
    }

    public function test_csrf_cookie_bootstrap_returns_no_content(): void
    {
        $this->getJson('/sanctum/csrf-cookie')->assertStatus(204);
    }

    public function test_unknown_json_route_returns_404_error_envelope(): void
    {
        $me = $this->user();

        $this->actingAs($me)->getJson('/nope/missing')->assertStatus(404)
            ->assertJsonStructure(['message']);
    }

    public function test_validation_errors_use_422_json_error_bag(): void
    {
        $me = $this->user();

        $this->actingAs($me)->postJson('/posts', [])->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['content', 'visibility']]);
    }

    public function test_store_post_json_request_responds_with_redirect(): void
    {
        $me = $this->user();

        $this->actingAs($me)->postJson('/posts', ['content' => 'API post', 'visibility' => 'public'])
            ->assertRedirect();

        static::assertDatabaseHas('posts', ['content' => 'API post', 'user_id' => $me->id]);
    }

    /* ---------------- notifications ---------------- */

    public function test_notification_count_returns_int_badges(): void
    {
        $me = $this->user();

        $this->actingAs($me)->getJson('/notifications/count')->assertOk()
            ->assertJsonStructure(['notifications', 'messages'])
            ->assertJson(['notifications' => 0, 'messages' => 0]);
    }

    public function test_notification_index_shape_and_pagination_keys(): void
    {
        $me = $this->user();
        $this->notif($me, ['kind' => 'like', 'excerpt' => 'liked your post', 'url' => '/feed']);

        $this->actingAs($me)->getJson('/notifications')->assertOk()
            ->assertJsonStructure([
                'data' => [['id', 'type', 'actor', 'excerpt', 'url', 'read_at', 'created_at']],
                'current_page',
                'last_page',
                'unread',
            ])
            ->assertJsonPath('unread', 1);
    }

    public function test_notification_mark_read_and_unread_round_trip(): void
    {
        $me = $this->user();
        $n = $this->notif($me, ['kind' => 'like', 'excerpt' => 'x', 'url' => '/feed']);

        $this->actingAs($me)->patchJson("/notifications/{$n->id}/read")->assertOk()
            ->assertJsonPath('id', $n->id)
            ->assertJsonPath('unread', 0)
            ->assertJsonPath('read_at', fn ($v) => is_string($v));

        $this->actingAs($me)->patchJson("/notifications/{$n->id}/read", ['action' => 'unread'])->assertOk()
            ->assertJsonPath('unread', 1)
            ->assertJsonPath('read_at', null);
    }

    public function test_cannot_touch_another_users_notification(): void
    {
        $me = $this->user();
        $other = $this->user();
        $n = $this->notif($other, ['kind' => 'like', 'excerpt' => 'x', 'url' => '/feed']);

        $this->actingAs($me)->patchJson("/notifications/{$n->id}/read")->assertStatus(403);
        static::assertNull($n->fresh()->read_at);
    }

    public function test_mark_all_read_reports_count(): void
    {
        $me = $this->user();
        for ($i = 0; $i < 3; $i++) {
            $this->notif($me, ['kind' => 'like']);
        }

        $this->actingAs($me)->patchJson('/notifications/read-all')->assertOk()->assertJson(['marked' => 3]);
    }

    public function test_since_param_trims_poller_results(): void
    {
        $me = $this->user();
        $ids = [];
        for ($i = 0; $i < 3; $i++) {
            $ids[] = $this->notif($me, ['kind' => 'like', 'excerpt' => "n{$i}"], now()->addSeconds($i))->id;
        }

        $this->actingAs($me)->getJson('/notifications?since='.$ids[1])->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.excerpt', 'n2');
    }

    /* ---------------- messaging ---------------- */

    public function test_message_search_returns_bounded_person_rows(): void
    {
        $me = User::factory()->create(['email_verified_at' => now(), 'name' => 'Ada Searchable', 'username' => 'adasearch']);
        $peer = User::factory()->create(['email_verified_at' => now(), 'name' => 'Bob Searchable', 'username' => 'bobsearch']);
        User::factory()->create(['name' => 'Ghost Deactivated', 'is_active' => false]);

        $this->actingAs($me)->getJson('/messages/search?q=searchable')->assertOk()
            ->assertJsonStructure(['data' => [['id', 'name', 'username', 'avatar_url', 'online']]])
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.username', 'bobsearch');
    }

    public function test_start_conversation_returns_message_payload(): void
    {
        $me = $this->user();
        $peer = $this->user();

        $this->actingAs($me)->postJson('/messages/conversations', [
            'receiver_id' => $peer->id,
            'body' => 'hello there',
        ])->assertOk()->assertJsonStructure(['message' => ['id', 'conversation_id', 'sender_id', 'body', 'is_me', 'created_at', 'read_at']])
            ->assertJsonPath('message.body', 'hello there')
            ->assertJsonPath('message.is_me', true)
            ->assertJsonPath('message.sender_id', $me->id);
    }

    public function test_start_conversation_validation_and_foreign_access(): void
    {
        $me = $this->user();

        $this->actingAs($me)->postJson('/messages/conversations', [])->assertStatus(422)
            ->assertJsonValidationErrors(['receiver_id', 'body']);

        $this->actingAs($me)->postJson('/messages/conversations', [
            'receiver_id' => 999999,
            'body' => 'hi',
        ])->assertStatus(422)->assertJsonValidationErrors('receiver_id');
    }

    public function test_send_message_to_existing_thread(): void
    {
        $me = $this->user();
        $peer = $this->user();
        $conversation = Conversation::oneToOne($me, $peer);

        $this->actingAs($me)->postJson("/messages/{$conversation->id}", ['body' => 'ping'])->assertOk()
            ->assertJsonPath('message.body', 'ping')
            ->assertJsonPath('conversation_id', $conversation->id);
    }

    public function test_thread_history_structure_and_ordering(): void
    {
        $me = $this->user();
        $peer = $this->user();
        $conversation = Conversation::oneToOne($me, $peer);
        for ($i = 1; $i <= 3; $i++) {
            $conversation->messages()->create([
                'conversation_id' => $conversation->id,
                'sender_id' => $peer->id,
                'body' => "m{$i}",
                'created_at' => now()->subSeconds(4 - $i),
            ]);
        }

        $this->actingAs($me)->getJson("/messages/{$conversation->id}/history")->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonStructure(['data' => [['id', 'conversation_id', 'sender' => ['id', 'name', 'username', 'avatar_url'], 'body', 'is_me', 'created_at']]])
            ->assertJsonPath('data.0.body', 'm1')
            ->assertJsonPath('has_more', false);
    }

    public function test_non_participant_cannot_read_thread(): void
    {
        $me = $this->user();
        $peer = $this->user();
        $outsider = $this->user();
        $conversation = Conversation::oneToOne($me, $peer);

        $this->actingAs($outsider)->getJson("/messages/{$conversation->id}/history")->assertStatus(403);
        $this->actingAs($outsider)->patchJson("/messages/{$conversation->id}/read")->assertStatus(403);
    }

    public function test_mark_thread_read_only_marks_incoming(): void
    {
        $me = $this->user();
        $peer = $this->user();
        $conversation = Conversation::oneToOne($me, $peer);
        $conversation->messages()->create(['conversation_id' => $conversation->id, 'sender_id' => $peer->id, 'body' => 'incoming']);
        $conversation->messages()->create(['conversation_id' => $conversation->id, 'sender_id' => $me->id, 'body' => 'outgoing']);

        $this->actingAs($me)->patchJson("/messages/{$conversation->id}/read")->assertOk()
            ->assertJson(['marked' => 1]);

        $mine = $conversation->messages()->where('sender_id', $me->id)->first();
        static::assertNull($mine->read_at);
    }

    /* ---------------- social toggles ---------------- */

    public function test_post_like_toggle_json_counts(): void
    {
        $me = $this->user();
        $author = $this->user();
        $post = Post::factory()->for($author, 'user')->create(['visibility' => 'public']);

        $this->actingAs($me)->postJson("/posts/{$post->id}/like")->assertOk()
            ->assertJson(['liked' => true, 'likes_count' => 1]);
        $this->actingAs($me)->postJson("/posts/{$post->id}/like")->assertOk()
            ->assertJson(['liked' => false, 'likes_count' => 0]);
    }

    public function test_comment_like_json_shape(): void
    {
        $me = $this->user();
        $author = $this->user();
        $post = Post::factory()->for($author, 'user')->create(['visibility' => 'public']);
        $comment = Comment::factory()->for($author, 'user')->for($post, 'post')->create();

        $this->actingAs($me)->postJson("/comments/{$comment->id}/like")->assertOk()
            ->assertJsonStructure(['liked', 'likes_count'])
            ->assertJson(['liked' => true, 'likes_count' => 1]);
    }

    public function test_friend_request_full_json_flow(): void
    {
        $me = $this->user();
        $target = $this->user();

        $this->actingAs($me)->postJson('/friends/requests', ['receiver_id' => $target->id])->assertOk()
            ->assertJson(['status' => 'created'])
            ->assertJsonStructure(['message']);

        $this->actingAs($me)->postJson('/friends/requests', ['receiver_id' => $target->id])->assertOk()
            ->assertJson(['status' => 'already_sent']);

        $friendship = Friendship::query()
            ->where('sender_id', $me->id)->where('receiver_id', $target->id)->firstOrFail();

        // {friendship} binds by id; {user} binds via getRouteKeyName() => username
        $this->actingAs($target)->patchJson("/friends/requests/{$friendship->id}", ['action' => 'accept'])->assertOk()
            ->assertJson(['status' => 'accept']);

        $this->actingAs($me)->deleteJson("/friends/{$target->username}")->assertOk()
            ->assertJson(['status' => 'unfriended']);
    }

    public function test_friend_request_rejects_self_and_inactive(): void
    {
        $me = $this->user();
        $ghost = User::factory()->create(['is_active' => false]);

        $this->actingAs($me)->postJson('/friends/requests', ['receiver_id' => $me->id])->assertStatus(422)
            ->assertJsonValidationErrors('receiver_id');
        $this->actingAs($me)->postJson('/friends/requests', ['receiver_id' => $ghost->id])->assertStatus(422)
            ->assertJsonValidationErrors('receiver_id');
    }

    public function test_follow_toggle_json(): void
    {
        $me = $this->user();
        $target = $this->user();

        $this->actingAs($me)->postJson("/users/{$target->username}/follow")->assertOk()
            ->assertJson(['is_following' => true, 'followers_count' => 1]);
        $this->actingAs($me)->deleteJson("/users/{$target->username}/follow")->assertOk()
            ->assertJson(['is_following' => false, 'followers_count' => 0]);
    }

    public function test_follow_self_is_forbidden(): void
    {
        $me = $this->user();

        $this->actingAs($me)->postJson("/users/{$me->username}/follow")->assertStatus(403);
    }

    public function test_suggestions_json_pagination_free_list(): void
    {
        $me = $this->user();
        $other = $this->user();

        $this->actingAs($me)->getJson('/suggestions?exclude[]='.$other->id)->assertOk()
            ->assertJsonStructure(['data']);
    }

    public function test_search_suggest_json(): void
    {
        $me = $this->user();
        $found = User::factory()->create(['email_verified_at' => now(), 'name' => 'Jill Suggester', 'username' => 'jillsug']);

        $this->actingAs($me)->getJson('/search/suggest?q=j')->assertOk()->assertJson(['items' => []]);
        $this->actingAs($me)->getJson('/search/suggest?q=jill')->assertOk()
            ->assertJsonStructure(['items' => [['type', 'label', 'sub', 'href']]])
            ->assertJsonPath('items.0.label', 'Jill Suggester');
    }

    public function test_group_join_leave_json_counts(): void
    {
        $creator = $this->user();
        $me = $this->user();
        $group = Group::factory()->create(['creator_id' => $creator->id, 'privacy' => 'public', 'slug' => 'open-circle']);
        $group->memberships()->create(['user_id' => $creator->id, 'role' => Group::ROLE_OWNER, 'status' => 'approved', 'joined_at' => now()]);
        $group->increment('members_count');

        $this->actingAs($me)->postJson("/g/{$group->slug}/join")->assertOk()
            ->assertJsonStructure(['status', 'members_count'])
            ->assertJsonPath('members_count', 2);

        $this->actingAs($me)->deleteJson("/g/{$group->slug}/leave")->assertOk()
            ->assertJson(['status' => 'left'])
            ->assertJsonPath('members_count', 1);
    }

    public function test_group_private_join_creates_request_json(): void
    {
        $creator = $this->user();
        $me = $this->user();
        $group = Group::factory()->create(['creator_id' => $creator->id, 'privacy' => 'private', 'slug' => 'locked-room']);
        $group->memberships()->create(['user_id' => $creator->id, 'role' => Group::ROLE_OWNER, 'status' => 'approved', 'joined_at' => now()]);
        $group->increment('members_count');

        $this->actingAs($me)->postJson("/g/{$group->slug}/join")->assertOk()
            ->assertJsonPath('members_count', 1);

        static::assertDatabaseHas('group_members', [
            'group_id' => $group->id, 'user_id' => $me->id, 'status' => 'pending',
        ]);
    }
}
