<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Friendship;
use App\Models\Like;
use App\Models\Post;
use App\Models\User;
use App\Notifications\CommentLiked;
use App\Notifications\CommentReplied;
use App\Notifications\PostCommented;
use App\Notifications\PostLiked;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommentSearchTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        return User::factory()->create(['email_verified_at' => now(), 'is_active' => true]);
    }

    /* ---------------- TASK-116: comment system ---------------- */

    public function test_comment_created_increments_counter_and_notifies_post_author(): void
    {
        $author = $this->user();
        $commenter = $this->user();
        $post = Post::factory()->for($author, 'user')->create(['visibility' => 'public']);

        $this->actingAs($commenter)->post('/posts/'.$post->id.'/comments', ['body' => 'Nice one!'])
            ->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('comments', ['post_id' => $post->id, 'user_id' => $commenter->id, 'body' => 'Nice one!']);
        $this->assertSame(1, $post->fresh()->comments_count);
        $this->assertSame(1, $author->notifications()->where('type', PostCommented::class)->count());
        $this->assertSame(0, $commenter->notifications()->count());
    }

    public function test_empty_comment_rejected_and_private_post_comments_forbidden(): void
    {
        $author = $this->user();
        $other = $this->user();
        $post = Post::factory()->for($author, 'user')->create(['visibility' => 'private']);

        $this->actingAs($other)->post('/posts/'.$post->id.'/comments', ['body' => '  '])
            ->assertSessionHasErrors('body');

        $this->actingAs($other)->post('/posts/'.$post->id.'/comments', ['body' => 'hi'])
            ->assertForbidden();
    }

    public function test_own_comment_edit_and_delete(): void
    {
        $me = $this->user();
        $other = $this->user();
        $post = Post::factory()->for($other, 'user')->create(['visibility' => 'public']);
        $comment = Comment::factory()->for($me, 'user')->for($post)->create();
        $post->forceFill(['comments_count' => 1])->save();

        $this->actingAs($me)->patch('/comments/'.$comment->id, ['body' => 'edited text'])
            ->assertRedirect();
        $this->assertSame('edited text', $comment->fresh()->body);
        $this->assertNotNull($comment->fresh()->edited_at);

        $stranger = $this->user();
        $this->actingAs($stranger)->patch('/comments/'.$comment->id, ['body' => 'hijack'])->assertForbidden();

        $this->actingAs($me)->delete('/comments/'.$comment->id)->assertRedirect();
        $this->assertSoftDeleted('comments', ['id' => $comment->id]);
        $this->assertSame(0, $post->fresh()->comments_count);
    }

    /* ---------------- TASK-117: nested replies ---------------- */

    public function test_reply_notifies_parent_author_and_flattens_beyond_two_levels(): void
    {
        $author = $this->user();
        $first = $this->user();
        $replier = $this->user();
        $third = $this->user();

        $post = Post::factory()->for($author, 'user')->create(['visibility' => 'public']);
        $root = Comment::factory()->for($first, 'user')->for($post)->create();

        // reply to root -> parent = root, notify root author
        $this->actingAs($replier)->post('/posts/'.$post->id.'/comments', [
            'body' => 'I agree', 'parent_id' => $root->id,
        ])->assertRedirect();
        $reply = Comment::latest('id')->first();

        $this->assertSame($root->id, $reply->parent_id);
        $this->assertSame(1, $first->notifications()->where('type', CommentReplied::class)->count());

        // reply to the reply -> must flatten onto the root (max 2 displayed levels)
        $this->actingAs($third)->post('/posts/'.$post->id.'/comments', [
            'body' => 'me too', 'parent_id' => $reply->id,
        ])->assertRedirect();
        $nested = Comment::latest('id')->first();

        $this->assertSame($root->id, $nested->parent_id);

        // post detail page ships root comments with replies nested
        $this->actingAs($author)->get('/posts/'.$post->id)->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('comments.data', 1)
                ->where('comments.data.0.id', $root->id)
                ->has('comments.data.0.replies', 2)
            );
    }

    public function test_reply_to_foreign_post_still_respects_visibility(): void
    {
        $author = $this->user();
        $intruder = $this->user();
        $post = Post::factory()->for($author, 'user')->create(['visibility' => 'private']);
        $root = Comment::factory()->for($author, 'user')->for($post)->create();

        $this->actingAs($intruder)->post('/posts/'.$post->id.'/comments', [
            'body' => 'hello?', 'parent_id' => $root->id,
        ])->assertForbidden();
    }

    /* ---------------- TASK-115: comment likes ---------------- */

    public function test_comment_like_toggles_counts_and_notifies_author(): void
    {
        $author = $this->user();
        $liker = $this->user();
        $post = Post::factory()->for($author, 'user')->create(['visibility' => 'public']);
        $comment = Comment::factory()->for($author, 'user')->for($post)->create();

        $this->actingAs($liker)->postJson('/comments/'.$comment->id.'/like')
            ->assertOk()->assertJson(['liked' => true, 'likes_count' => 1]);
        $this->assertSame(1, $comment->fresh()->likes_count);
        $this->assertSame(1, $author->notifications()->where('type', CommentLiked::class)->count());

        $this->actingAs($liker)->postJson('/comments/'.$comment->id.'/like')
            ->assertOk()->assertJson(['liked' => false, 'likes_count' => 0]);
        $this->assertSame(0, Like::query()->where('likeable_type', Comment::class)->count());
    }

    public function test_comment_like_hidden_on_invisible_post(): void
    {
        $author = $this->user();
        $stranger = $this->user();
        $post = Post::factory()->for($author, 'user')->create(['visibility' => 'private']);
        $comment = Comment::factory()->for($author, 'user')->for($post)->create();

        $this->actingAs($stranger)->postJson('/comments/'.$comment->id.'/like')->assertForbidden();
    }

    /* ---------------- TASK-114: post-like notification debounce ---------------- */

    public function test_post_like_notification_is_debounced_across_relikes(): void
    {
        $author = $this->user();
        $liker = $this->user();
        $post = Post::factory()->for($author, 'user')->create(['visibility' => 'public']);

        foreach ([1, 2, 3] as $i) {
            $this->actingAs($liker)->postJson('/posts/'.$post->id.'/like')->assertOk(); // like
            $this->actingAs($liker)->postJson('/posts/'.$post->id.'/like')->assertOk(); // unlike
        }

        $this->assertSame(1, $author->notifications()->where('type', PostLiked::class)->count());
    }

    /* ---------------- deleting removes replies + likes ---------------- */

    public function test_deleting_root_comment_removes_its_replies_and_likes(): void
    {
        $me = $this->user();
        $other = $this->user();
        $post = Post::factory()->for($other, 'user')->create(['visibility' => 'public']);
        $root = Comment::factory()->for($me, 'user')->for($post)->create();
        $reply = Comment::factory()->for($me, 'user')->for($post)->create(['parent_id' => $root->id]);
        Like::create(['user_id' => $other->id, 'likeable_id' => $reply->id, 'likeable_type' => Comment::class]);
        $post->forceFill(['comments_count' => 2])->save();

        $this->actingAs($me)->delete('/comments/'.$root->id)->assertRedirect();

        $this->assertSoftDeleted('comments', ['id' => $reply->id]);
        $this->assertSame(0, $post->fresh()->comments_count);
        $this->assertSame(0, Like::query()->where('likeable_type', Comment::class)->count());
    }

    /* ---------------- TASK-118: user search ---------------- */

    public function test_search_finds_users_by_name_and_username_with_status(): void
    {
        $me = $this->user();
        $budi = User::factory()->create(['name' => 'Budi Santoso', 'username' => 'budi_s', 'email_verified_at' => now(), 'is_active' => true]);
        $siti = User::factory()->create(['name' => 'Siti Aminah', 'username' => 'siti_a', 'email_verified_at' => now(), 'is_active' => true]);
        Friendship::create(['sender_id' => $me->id, 'receiver_id' => $budi->id, 'status' => 'accepted', 'accepted_at' => now()]);

        $this->actingAs($me)->get('/search?q=budi_s')->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Search/Index')
                ->has('people.data', 1)
                ->where('people.data.0.username', 'budi_s')
                ->where('people.data.0.friend_status', 'friends')
            );

        $this->actingAs($me)->get('/search?q=santoso')->assertOk()
            ->assertInertia(fn ($page) => $page->has('people.data', 1));

        $this->actingAs($me)->get('/search?q=amina')->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('people.data.0.username', 'siti_a')
                ->where('people.data.0.friend_status', 'none')
            );

        // inactive / soft-deleted users are hidden
        $siti->update(['is_active' => false]);
        $this->actingAs($me)->get('/search?q=amina')->assertOk()
            ->assertInertia(fn ($page) => $page->has('people.data', 0));
    }


    public function test_foreign_comment_cannot_be_edited_or_deleted(): void
    {
        $author = $this->user();
        $stranger = $this->user();
        $post = \App\Models\Post::factory()->for($author, 'user')->create(['visibility' => 'public']);
        $comment = \App\Models\Comment::factory()->for($author, 'user')->for($post, 'post')->create();

        $this->actingAs($stranger)->patch("/comments/{$comment->id}", ['body' => 'hijacked'])->assertForbidden();
        $this->actingAs($stranger)->deleteJson("/comments/{$comment->id}")->assertForbidden();

        static::assertDatabaseHas('comments', ['id' => $comment->id, 'body' => $comment->body]);
    }

    public function test_empty_comment_update_rejected(): void
    {
        $me = $this->user();
        $post = \App\Models\Post::factory()->for($me, 'user')->create(['visibility' => 'public']);
        $comment = \App\Models\Comment::factory()->for($me, 'user')->for($post, 'post')->create(['body' => 'keep me']);

        $this->actingAs($me)->patch("/comments/{$comment->id}", ['body' => ''])->assertSessionHasErrors('body');
        static::assertDatabaseHas('comments', ['id' => $comment->id, 'body' => 'keep me']);
    }

    public function test_comment_like_toggle_rounds_counts_back_to_zero(): void
    {
        $author = $this->user();
        $liker = $this->user();
        $post = \App\Models\Post::factory()->for($author, 'user')->create(['visibility' => 'public']);
        $comment = \App\Models\Comment::factory()->for($author, 'user')->for($post, 'post')->create();

        $this->actingAs($liker)->postJson("/comments/{$comment->id}/like")->assertOk()
            ->assertJson(['liked' => true, 'likes_count' => 1]);
        $this->actingAs($liker)->postJson("/comments/{$comment->id}/like")->assertOk()
            ->assertJson(['liked' => false, 'likes_count' => 0]);
    }

    public function test_empty_query_renders_null_sections(): void
    {
        $me = $this->user();

        $this->actingAs($me)->get('/search?q=')->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('q', '')
                ->where('people', null)
                ->where('posts', null)
                ->where('groups', null));
    }

    public function test_group_search_matches_name_and_stays_public(): void
    {
        $me = $this->user();
        $creator = $this->user();
        \App\Models\Group::factory()->create(['name' => 'Urban Gardening', 'creator_id' => $creator->id, 'privacy' => 'public', 'slug' => 'urban-gardening']);
        \App\Models\Group::factory()->create(['name' => 'Secret Cellar', 'creator_id' => $creator->id, 'privacy' => 'private', 'slug' => 'secret-cellar']);

        $this->actingAs($me)->get('/search?q=gardening&type=groups')->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('groups.data', 1)
                ->where('groups.data.0.slug', 'urban-gardening'));

        $this->actingAs($me)->get('/search?q=cellar')->assertOk()
            ->assertInertia(fn ($page) => $page->has('groups.data', 0));
    }
}
