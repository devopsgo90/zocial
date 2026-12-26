<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_shows_the_users_posts_comments_and_shares_in_full(): void
    {
        $viewer = User::factory()->create();
        $owner = User::factory()->create();

        $post = Post::factory()->for($owner)->create([
            'content' => 'Owner post body',
            'visibility' => 'public',
        ]);

        $comment = Comment::factory()->for($owner)->create([
            'post_id' => $post->id,
            'body' => 'Owner comment body',
        ]);

        $original = Post::factory()->for($owner)->create([
            'content' => 'Original shared post',
            'visibility' => 'public',
        ]);

        $share = Post::factory()->for($owner)->create([
            'content' => 'My share note',
            'visibility' => 'public',
            'shared_post_id' => $original->id,
        ]);

        Comment::factory()->for($viewer)->create([
            'post_id' => $post->id,
            'body' => 'Stranger comment',
        ]);

        $this->actingAs($viewer)
            ->get(route('profile.show', $owner))
            ->assertInertia(function ($page) use ($post, $comment, $share, $original) {
                $page->component('Profile/Show')
                    ->where('activity.posts.data', fn ($posts) => collect($posts)->pluck('id')->contains($post->id)
                        && collect($posts)->pluck('id')->contains($original->id)
                        && ! collect($posts)->pluck('id')->contains($share->id)
                        && collect($posts)->every(fn ($p) => is_array($p['author'] ?? null) && ($p['author']['name'] ?? null) !== null))
                    ->where('activity.comments.data', fn ($comments) => collect($comments)->pluck('id')->all() === [$comment->id])
                    ->where('activity.comments.data.0.content', 'Owner comment body')
                    ->where('activity.comments.data.0.post.content', 'Owner post body')
                    ->where('activity.comments.data.0.post.author.name', $post->user->name)
                    ->where('activity.shares.data.0.id', $share->id)
                    ->where('activity.shares.data.0.author.name', $share->user->name)
                    ->where('activity.shares.data.0.shared_post.id', $original->id)
                    ->where('activity.shares.data.0.shared_post.author.name', $original->user->name);
            });
    }

    public function test_load_more_uses_a_cursor_per_tab(): void
    {
        $viewer = User::factory()->create();
        $owner = User::factory()->create();

        foreach (range(1, 12) as $i) {
            Post::factory()->for($owner)->create(['content' => "Post {$i}", 'visibility' => 'public']);
        }

        $first = $this->actingAs($viewer)->get(route('profile.show', $owner));
        $props = $first->original->getData()['page']['props'];
        $cursor = $props['activity']['posts']['next_cursor'];
        $firstId = $props['activity']['posts']['data'][0]['id'];

        $this->assertNotNull($cursor);

        $this->actingAs($viewer)
            ->get(route('profile.show', $owner).'?'.http_build_query(['activity_posts' => $cursor]))
            ->assertInertia(function ($page) use ($firstId) {
                $page->component('Profile/Show')
                    ->where('activity.posts.data', fn ($posts) => count($posts) === 2
                        && ! collect($posts)->pluck('id')->contains($firstId))
                    ->where('activity.posts.next_cursor', fn ($next) => $next === null)
                    ->where('activity.comments.data', fn ($comments) => collect($comments)->isEmpty());
            });
    }

    public function test_private_activity_is_hidden_from_others_and_visible_to_self(): void
    {
        $viewer = User::factory()->create();
        $owner = User::factory()->create();

        $privatePost = Post::factory()->for($owner)->create([
            'content' => 'Private post',
            'visibility' => 'private',
        ]);

        $privateComment = Comment::factory()->for($owner)->create([
            'post_id' => $privatePost->id,
            'body' => 'Private comment',
        ]);

        $privateOriginal = Post::factory()->for($owner)->create([
            'content' => 'Private original',
            'visibility' => 'private',
        ]);

        $privateShare = Post::factory()->for($owner)->create([
            'content' => 'Private share',
            'visibility' => 'private',
            'shared_post_id' => $privateOriginal->id,
        ]);

        $this->actingAs($viewer)
            ->get(route('profile.show', $owner))
            ->assertInertia(function ($page) use ($privatePost, $privateComment, $privateShare) {
                $page->component('Profile/Show')
                    ->where('activity.posts.data', fn ($posts) => collect($posts)->pluck('id')->doesntContain($privatePost->id))
                    ->where('activity.comments.data', fn ($comments) => collect($comments)->pluck('id')->doesntContain($privateComment->id))
                    ->where('activity.shares.data', fn ($shares) => collect($shares)->pluck('id')->doesntContain($privateShare->id));
            });

        $this->actingAs($owner)
            ->get(route('profile.show', $owner))
            ->assertInertia(function ($page) use ($privatePost, $privateComment, $privateShare) {
                $page->component('Profile/Show')
                    ->where('activity.posts.data', fn ($posts) => collect($posts)->pluck('id')->contains($privatePost->id))
                    ->where('activity.comments.data', fn ($comments) => collect($comments)->pluck('id')->contains($privateComment->id))
                    ->where('activity.shares.data', fn ($shares) => collect($shares)->pluck('id')->contains($privateShare->id));
            });
    }
}
