<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use App\Notifications\CommentLiked;
use App\Notifications\FriendRequestReceived;
use App\Notifications\MessageReceived;
use App\Notifications\PostLiked;
use App\Notifications\PostShared;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationsTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $attrs = []): User
    {
        return User::factory()->create(['email_verified_at' => now(), 'is_active' => true] + $attrs);
    }

    public function test_notifications_page_lists_shaped_items(): void
    {
        $me = $this->user();
        $fan = $this->user();
        $post = Post::factory()->for($me, 'user')->create(['visibility' => 'public']);

        $this->actingAs($fan)->postJson('/posts/'.$post->id.'/like')->assertOk();

        $resp = $this->actingAs($me)->get('/notifications')->assertOk();
        $resp->assertInertia(fn ($page) => $page->component('Notifications/Index'));
        $rows = $resp->viewData()['page']['props']['notifications']['data'];

        $this->assertCount(1, $rows);
        $this->assertSame('post_liked', $rows[0]['type']);
        $this->assertSame($fan->username, $rows[0]['actor']['username']);
        $this->assertSame('liked your post', $rows[0]['excerpt']);
        $this->assertNull($rows[0]['read_at']);
        $this->assertStringContainsString('/posts/'.$post->id, $rows[0]['url']);
    }

    public function test_count_endpoint_and_shared_props(): void
    {
        $me = $this->user();
        $fan = $this->user();
        $post = Post::factory()->for($me, 'user')->create(['visibility' => 'public']);
        $this->actingAs($fan)->postJson('/posts/'.$post->id.'/like');
        $this->actingAs($fan)->postJson('/messages/conversations', ['receiver_id' => $me->id, 'body' => 'yo']);

        $this->actingAs($me)->getJson('/notifications/count')->assertOk()
            ->assertJson(['notifications' => 2, 'messages' => 1]);

        // shared Inertia props expose the badge counters on every page
        $this->actingAs($me)->get('/feed')->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('unreadNotifications', 2)
                ->where('unreadMessages', 1));
    }

    public function test_mark_read_unread_and_read_all(): void
    {
        $me = $this->user();
        $fan = $this->user();
        $post = Post::factory()->for($me, 'user')->create(['visibility' => 'public']);
        $this->actingAs($fan)->postJson('/posts/'.$post->id.'/like');
        $this->actingAs($fan)->postJson('/messages/conversations', ['receiver_id' => $me->id, 'body' => 'yo']);

        $nid = $me->notifications()->first()->id;

        $this->actingAs($me)->patchJson('/notifications/'.$nid.'/read')
            ->assertOk()->assertJsonPath('read_at', fn ($v) => $v !== null)
            ->assertJsonPath('unread', 1);

        // only the recipient may mutate
        $stalker = $this->user();
        $this->actingAs($stalker)->patchJson('/notifications/'.$nid.'/read')->assertForbidden();

        $this->actingAs($me)->patchJson('/notifications/'.$nid.'/read', ['action' => 'unread'])
            ->assertOk()->assertJsonPath('unread', 2);

        $this->actingAs($me)->patchJson('/notifications/read-all')->assertOk()->assertJson(['marked' => 2]);
        $this->assertSame(0, $me->notifications()->whereNull('read_at')->count());

        // unread filter
        $this->actingAs($me)->get('/notifications?filter=unread')->assertOk()
            ->assertInertia(fn ($page) => $page->has('notifications.data', 0));
    }

    /* ---------------- TASK-127: settings-gated delivery ---------------- */

    public function test_like_notifications_respect_user_settings(): void
    {
        $me = $this->user();
        $fan = $this->user();
        \App\Models\UserSettings::forUser($me)->update(['notify_likes' => false]);

        $post = Post::factory()->for($me, 'user')->create(['visibility' => 'public']);
        $this->actingAs($fan)->postJson('/posts/'.$post->id.'/like')->assertOk();

        $this->assertSame(0, $me->notifications()->where('type', PostLiked::class)->count());
        $this->assertSame(0, $me->notifications()->count());
    }

    public function test_message_notifications_respect_settings_and_comment_likes_flow(): void
    {
        $author = $this->user();
        \App\Models\UserSettings::forUser($author)->update(['notify_messages' => false]);
        $fan = $this->user();

        $this->actingAs($fan)->postJson('/messages/conversations', ['receiver_id' => $author->id, 'body' => 'hi'])
            ->assertOk();
        $this->assertSame(0, $author->notifications()->where('type', MessageReceived::class)->count());

        // comment likes still notify when their toggle is on
        $post = Post::factory()->for($author, 'user')->create(['visibility' => 'public']);
        $comment = \App\Models\Comment::factory()->for($author, 'user')->for($post)->create();
        $this->actingAs($fan)->postJson('/comments/'.$comment->id.'/like')->assertOk();
        $this->assertSame(1, $author->notifications()->where('type', CommentLiked::class)->count());
    }

    public function test_share_notifies_original_author(): void
    {
        $author = $this->user();
        $sharer = $this->user();
        $post = Post::factory()->for($author, 'user')->create(['visibility' => 'public']);

        $this->actingAs($sharer)->post('/posts/'.$post->id.'/share', [
            'comment' => 'look at this',
            'visibility' => 'public',
        ])->assertRedirect();

        $this->assertSame(1, $author->notifications()->where('type', PostShared::class)->count());
    }

    public function test_self_actions_never_notify_self(): void
    {
        $me = $this->user();
        $post = Post::factory()->for($me, 'user')->create(['visibility' => 'public']);

        $this->actingAs($me)->postJson('/posts/'.$post->id.'/like')->assertOk();
        $this->actingAs($me)->post('/posts/'.$post->id.'/comments', ['body' => 'selfie note'])->assertRedirect();
        $this->actingAs($me)->post('/posts/'.$post->id.'/share', ['visibility' => 'public'])->assertRedirect();

        $this->assertSame(0, $me->notifications()->count());
    }

    public function test_friend_request_notification_shape(): void
    {
        $me = $this->user();
        $them = $this->user();
        $this->actingAs($them)->postJson('/friends/requests', ['receiver_id' => $me->id])->assertOk();

        $row = $me->notifications()->firstWhere('type', FriendRequestReceived::class);
        $this->assertNotNull($row);
        $this->assertSame('friend_request', $row->data['kind']);
        $this->assertStringContainsString('friend-requests', $row->data['url']);
    }

    public function test_since_param_returns_new_items_for_poller(): void
    {
        $me = $this->user();
        $fan = $this->user();
        $p1 = Post::factory()->for($me, 'user')->create(['visibility' => 'public']);
        $this->actingAs($fan)->postJson('/posts/'.$p1->id.'/like');
        $first = $me->notifications()->first();

        $p2 = Post::factory()->for($me, 'user')->create(['visibility' => 'public']);
        $this->actingAs($fan)->postJson('/posts/'.$p2->id.'/like');

        $json = $this->actingAs($me)->getJson('/notifications?since='.$first->id)->assertOk()->json('data');
        $this->assertCount(1, $json);
    }
}
