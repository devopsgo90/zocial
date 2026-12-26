<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Like;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-283 (2026-12-26): GET /posts/{post}/likes and GET /comments/{comment}/likes
 * back the "who liked" popover opened by the heart button.
 */
class LikerListTest extends TestCase
{
    use RefreshDatabase;

    public function test_post_likers_listed_oldest_first_with_you_liked_flag(): void
    {
        $me = User::factory()->create();
        $alice = User::factory()->create();
        $bob = User::factory()->create(['avatar_path' => 'avatars/bob.jpg']);
        $post = Post::factory()->for($alice, 'user')->create(['visibility' => 'public']);

        Like::factory()->forPost($post)->create(['user_id' => $bob->id, 'created_at' => now()->subMinutes(2)]);
        Like::factory()->forPost($post)->create(['user_id' => $me->id, 'created_at' => now()->subMinute()]);

        $response = $this->actingAs($me)->getJson("/posts/{$post->id}/likes");

        $response->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('you_liked', true)
            // oldest like first (bob then me)
            ->assertJsonPath('users.0.id', $bob->id)
            ->assertJsonPath('users.1.id', $me->id)
            ->assertJsonPath('users.0.username', $bob->username)
            ->assertJsonPath('users.0.name', $bob->name)
            ->assertJsonPath('users.0.avatar_url', fn ($url) => is_string($url) && str_starts_with($url, 'http'));
    }

    public function test_comment_likers_listed(): void
    {
        $me = User::factory()->create(['avatar_path' => 'avatars/me.jpg']);
        $alice = User::factory()->create(['avatar_path' => 'avatars/alice.jpg']);
        $post = Post::factory()->for($alice, 'user')->create(['visibility' => 'public']);
        $comment = Comment::factory()->for($post)->for($me, 'user')->create();
        Like::factory()->forComment($comment)->create(['user_id' => $alice->id, 'created_at' => now()->subMinute()]);
        Like::factory()->forComment($comment)->create(['user_id' => $me->id, 'created_at' => now()]);

        $response = $this->actingAs($me)->getJson("/comments/{$comment->id}/likes");

        $response->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('you_liked', true)
            ->assertJsonCount(2, 'users');
    }

    public function test_private_post_likers_hidden_from_stranger(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $post = Post::factory()->for($owner, 'user')->create(['visibility' => 'private']);
        Like::factory()->forPost($post)->create(['user_id' => $stranger->id]);

        $this->actingAs($stranger)->getJson("/posts/{$post->id}/likes")->assertForbidden();
    }

    public function test_missing_comment_returns_404(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->getJson('/comments/999999/likes')->assertNotFound();
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $post = Post::factory()->create(['visibility' => 'public']);

        $this->get("/posts/{$post->id}/likes")->assertRedirect('/auth/login');
        $this->getJson("/posts/{$post->id}/likes")->assertUnauthorized();
    }
}
