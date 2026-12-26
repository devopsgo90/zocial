<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AlwaysVisibleAccountFeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_friends_only_post_by_always_visible_account_appears_for_non_friend(): void
    {
        $newsviral = User::factory()->create(['username' => 'newsviral']);
        $viewer = User::factory()->create();

        $post = $newsviral->posts()->create([
            'content' => 'News for everyone',
            'visibility' => Post::VISIBILITY_FRIENDS,
        ]);

        $this->actingAs($viewer)
            ->get('/feed')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where(
                'posts.data',
                fn ($posts) => collect($posts)->pluck('id')->contains($post->id)
            ));

        $this->actingAs($viewer)->get('/posts/'.$post->id)->assertOk();
    }

    public function test_new_friends_post_by_always_visible_account_is_visible_to_non_friend(): void
    {
        $newsviral = User::factory()->create(['username' => 'newsviral']);
        $viewer = User::factory()->create();

        $this->actingAs($newsviral)->post('/posts', [
            'content' => 'Fresh news for everyone',
            'visibility' => 'friends',
        ])->assertRedirect();

        $post = Post::where('content', 'Fresh news for everyone')->firstOrFail();

        $this->actingAs($viewer)
            ->get('/feed')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where(
                'posts.data',
                fn ($posts) => collect($posts)->pluck('id')->contains($post->id)
            ));
    }

    public function test_friends_only_post_by_normal_user_still_hidden_from_non_friend(): void
    {
        $author = User::factory()->create();
        $viewer = User::factory()->create();

        $post = $author->posts()->create([
            'content' => 'Friends only',
            'visibility' => Post::VISIBILITY_FRIENDS,
        ]);

        $this->actingAs($viewer)
            ->get('/feed')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where(
                'posts.data',
                fn ($posts) => ! collect($posts)->pluck('id')->contains($post->id)
            ));
    }

    public function test_profile_shows_always_visible_post_to_non_friend(): void
    {
        $newsviral = User::factory()->create(['username' => 'newsviral']);
        $viewer = User::factory()->create();

        $post = $newsviral->posts()->create([
            'content' => 'Profile news for everyone',
            'visibility' => Post::VISIBILITY_FRIENDS,
        ]);

        $this->actingAs($viewer)
            ->get('/u/newsviral')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where(
                'activity.posts.data',
                fn ($posts) => collect($posts)->pluck('id')->contains($post->id)
            ));
    }
}
