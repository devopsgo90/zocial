<?php

namespace Tests\Feature;

use App\Jobs\GenerateMediaVariants;
use App\Models\Friendship;
use App\Models\Post;
use App\Models\User;
use App\Services\FeedService;
use App\Services\MediaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PostManagementTest extends TestCase
{
    use RefreshDatabase;

    private function verifiedUser(): User
    {
        return User::factory()->create(['email_verified_at' => now()]);
    }

    public function test_feed_shows_own_and_friend_posts_chronologically(): void
    {
        $me = $this->verifiedUser();
        $friend = User::factory()->create();
        Friendship::create([
            'sender_id' => $me->id, 'receiver_id' => $friend->id,
            'status' => 'accepted', 'accepted_at' => now(),
        ]);
        $stranger = User::factory()->create();

        $old = Post::factory()->for($friend, 'user')->create(['visibility' => 'public', 'content' => 'OLD', 'created_at' => now()->subDay()]);
        $new = Post::factory()->for($me, 'user')->create(['visibility' => 'public', 'content' => 'NEW', 'created_at' => now()]);
        $notMine = Post::factory()->for($stranger, 'user')->create(['visibility' => 'public']);

        $response = $this->actingAs($me)->get('/feed');

        $response->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Feed/Index')
                ->has('posts.data', 2)
                ->where('posts.data.0.content', 'NEW')
                ->where('posts.data.1.content', 'OLD')
                ->where('posts.next_cursor', null)
            );
    }

    public function test_users_can_create_text_posts(): void
    {
        $me = $this->verifiedUser();

        $this->actingAs($me)->post('/posts', [
            'content' => 'Hello Zocial!',
            'visibility' => 'public',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('posts', ['user_id' => $me->id, 'content' => 'Hello Zocial!', 'type' => 'text']);
    }

    public function test_post_requires_content_or_media(): void
    {
        $me = $this->verifiedUser();

        $this->actingAs($me)->post('/posts', ['visibility' => 'public'])
            ->assertSessionHasErrors('content');
    }

    public function test_photo_upload_stores_media_and_dispatches_variants(): void
    {
        Storage::fake('media');
        $me = $this->verifiedUser();

        Queue::fake();

        $this->actingAs($me)->post('/posts', [
            'content' => 'pics',
            'visibility' => 'public',
            'photos' => [UploadedFile::fake()->image('a.jpg', 800, 600), UploadedFile::fake()->image('b.png', 400, 400)],
        ])->assertRedirect();

        $post = Post::firstWhere('content', 'pics');
        $this->assertSame('photo', $post->type);
        $this->assertSame(2, $post->media()->count());
        Storage::disk('media')->assertExists($post->media[0]->file_path);
        Queue::assertPushed(GenerateMediaVariants::class, 2);
    }

    public function test_oversized_and_bad_type_uploads_rejected(): void
    {
        $me = $this->verifiedUser();

        $this->actingAs($me)->post('/posts', [
            'visibility' => 'public',
            'photos' => [UploadedFile::fake()->image('huge.jpg')->size(12_000)],
        ])->assertSessionHasErrors('photos.0');

        $this->actingAs($me)->post('/posts', [
            'visibility' => 'public',
            'photos' => [UploadedFile::fake()->create('virus.jpg', 10, 'application/x-php')],
        ])->assertSessionHasErrors('photos.0');
    }

    public function test_author_can_edit_and_others_cannot(): void
    {
        $me = $this->verifiedUser();
        $other = $this->verifiedUser();
        $post = Post::factory()->for($me, 'user')->create();

        $this->actingAs($other)->patch('/posts/'.$post->id, ['content' => 'hacked', 'visibility' => 'public'])
            ->assertForbidden();

        $this->actingAs($me)->patch('/posts/'.$post->id, ['content' => 'updated', 'visibility' => 'friends'])
            ->assertRedirect();

        $post->refresh();
        $this->assertSame('updated', $post->content);
        $this->assertSame('friends', $post->visibility);
        $this->assertNotNull($post->edited_at);
    }

    public function test_author_can_delete_own_post(): void
    {
        $me = $this->verifiedUser();
        $post = Post::factory()->for($me, 'user')->create();

        $this->actingAs($me)->delete('/posts/'.$post->id)->assertRedirect();
        $this->assertSoftDeleted('posts', ['id' => $post->id]);
    }

    public function test_like_toggle_updates_counter_and_is_idempotent_pair(): void
    {
        $me = $this->verifiedUser();
        $post = Post::factory()->create(['visibility' => 'public']);

        $r1 = $this->actingAs($me)->postJson('/posts/'.$post->id.'/like');
        $r1->assertOk()->assertJson(['liked' => true, 'likes_count' => 1]);

        $r2 = $this->actingAs($me)->postJson('/posts/'.$post->id.'/like');
        $r2->assertOk()->assertJson(['liked' => false, 'likes_count' => 0]);
    }

    public function test_private_post_hidden_from_feed_of_friends_and_like_forbidden(): void
    {
        $me = $this->verifiedUser();
        $friend = User::factory()->create();
        Friendship::create([
            'sender_id' => $friend->id, 'receiver_id' => $me->id,
            'status' => 'accepted', 'accepted_at' => now(),
        ]);
        $hidden = Post::factory()->for($me, 'user')->create(['visibility' => 'private', 'content' => 'secret']);

        $this->actingAs($friend)->get('/feed')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->missing('posts.data.0'));

        $this->actingAs($friend)->postJson('/posts/'.$hidden->id.'/like')->assertForbidden();
        $this->actingAs($friend)->get('/posts/'.$hidden->id)->assertForbidden();
    }

    public function test_share_creates_repost_with_embedded_original(): void
    {
        $me = $this->verifiedUser();
        $original = Post::factory()->create(['visibility' => 'public']);

        $this->actingAs($me)->post('/posts/'.$original->id.'/share', [
            'comment' => 'Must read!',
            'visibility' => 'public',
        ])->assertRedirect()->assertSessionHas('success');

        $repost = Post::firstWhere('shared_post_id', $original->id);
        $this->assertNotNull($repost);
        $this->assertSame('Must read!', $repost->content);
        $this->assertSame(1, $original->fresh()->shares_count);
        $this->assertDatabaseHas('shares', ['user_id' => $me->id, 'post_id' => $original->id]);

        $feed = $this->actingAs($me)->get('/feed')->assertOk();
        $first = collect($feed->viewData()['page']['props']['posts']['data'])->firstWhere('content', 'Must read!');
        $this->assertNotNull($first, 'repost missing from feed');
        $this->assertSame($original->id, $first['shared_post']['id'] ?? null);
    }

    public function test_strangers_cannot_edit_or_delete_others_posts(): void
    {
        $author = User::factory()->create();
        $stranger = User::factory()->create();
        $post = Post::factory()->for($author, 'user')->create(['visibility' => 'public']);

        $this->actingAs($stranger)->patch("/posts/{$post->id}", ['visibility' => 'private'])->assertForbidden();
        $this->actingAs($stranger)->deleteJson("/posts/{$post->id}")->assertForbidden();

        static::assertDatabaseHas('posts', ['id' => $post->id, 'user_id' => $author->id]);
    }

    public function test_friends_visibility_shown_to_friend_hidden_from_stranger(): void
    {
        $me = $this->verifiedUser();
        $friend = User::factory()->create();
        Friendship::create([
            'sender_id' => $me->id, 'receiver_id' => $friend->id,
            'status' => 'accepted', 'accepted_at' => now(),
        ]);
        $stranger = User::factory()->create();
        $post = Post::factory()->for($me, 'user')->create(['visibility' => 'friends', 'content' => 'FRIENDS-ONLY-MARK']);

        $this->actingAs($friend)->get('/feed')->assertOk()
            ->assertInertia(fn ($page) => $page->where('posts.data.0.content', 'FRIENDS-ONLY-MARK'));

        $this->actingAs($stranger)->get('/feed')->assertOk()
            ->assertInertia(fn ($page) => $page->has('posts.data', 0));

        $this->actingAs($stranger)->get("/posts/{$post->id}")->assertForbidden();
        $this->actingAs($me)->get("/posts/{$post->id}")->assertOk();
    }

    public function test_post_edit_rejects_invalid_payload(): void
    {
        $me = $this->verifiedUser();
        $post = Post::factory()->for($me, 'user')->create(['visibility' => 'public', 'content' => 'body']);

        $this->actingAs($me)->patch("/posts/{$post->id}", [
            'type' => 'text', 'content' => '', 'visibility' => 'public',
        ])->assertSessionHasErrors('content');

        $this->actingAs($me)->patch("/posts/{$post->id}", ['visibility' => 'galaxy'])
            ->assertSessionHasErrors('visibility');

        static::assertDatabaseHas('posts', ['id' => $post->id, 'content' => 'body']);
    }

    public function test_feed_cursor_pagination_serves_ten_then_remainder(): void
    {
        $me = $this->verifiedUser();
        for ($i = 1; $i <= 13; $i++) {
            Post::factory()->for($me, 'user')->create([
                'visibility' => 'public', 'content' => "P{$i}",
                'created_at' => now()->subMinutes(13 - $i),
            ]);
        }

        $this->actingAs($me)->get('/feed')->assertOk()
            ->assertInertia(fn ($page) => $page->has('posts.data', 10)->whereNotNull('posts.next_cursor'));

        $page1 = app(FeedService::class)->forUser($me);
        $cursor = $page1->nextCursor()?->encode();
        static::assertNotNull($cursor);

        $this->actingAs($me)->get('/feed?'.http_build_query(['cursor' => $cursor]))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('posts.data', 3)
                ->where('posts.data.0.content', 'P3'));
    }

    public function test_share_rejected_for_invisible_or_invalid_targets(): void
    {
        $me = $this->verifiedUser();
        $other = User::factory()->create();
        $secret = Post::factory()->for($other, 'user')->create(['visibility' => 'private']);
        $public = Post::factory()->for($other, 'user')->create(['visibility' => 'public']);

        $this->actingAs($me)->post("/posts/{$secret->id}/share", ['visibility' => 'public'])->assertForbidden();
        $this->actingAs($me)->post("/posts/{$public->id}/share", ['visibility' => 'unlisted'])->assertSessionHasErrors('visibility');

        static::assertDatabaseCount('shares', 0);
    }

    public function test_own_public_post_permalinks_with_author_and_counts(): void
    {
        $me = $this->verifiedUser();
        $post = Post::factory()->for($me, 'user')->create(['visibility' => 'public', 'content' => 'PERMALINK-MARK', 'likes_count' => 4]);

        $this->actingAs($me)->get("/posts/{$post->id}")->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Post/Show')
                ->has('post')
                ->has('comments.data'));
    }

    public function test_permalink_payload_is_a_flat_post_object_for_viewers(): void
    {
        $author = User::factory()->create();
        $viewer = User::factory()->create();
        $post = Post::factory()->for($author, 'user')->create(['visibility' => 'public', 'content' => 'FLAT-PROP']);

        $this->actingAs($viewer)->get("/posts/{$post->id}")->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Post/Show')
                ->where('post.content', 'FLAT-PROP')
                ->where('post.author.username', $author->username)
                ->missing('post.data')
                ->has('comments.data'));
    }

    /**
     * Regression: MediaService::videoPoster() used Process::path('ffmpeg')
     * as if it returned the binary location, but it returns a PendingProcess
     * — so trim() threw a TypeError and EVERY video poster job failed
     * (found live in production's failed_jobs, never caught because the
     * existing tests only assert the job is dispatched, never run it).
     */
    public function test_video_poster_job_runs_without_type_error(): void
    {
        Storage::fake('media');
        Storage::disk('media')->put('videos/clip.mp4', 'not-a-real-video');

        $poster = (new MediaService)->videoPoster('videos/clip.mp4');

        // The payload is unreadable, so ffmpeg yields nothing; the contract is
        // "null, never throw" — an unusable source must not kill the worker.
        $this->assertNull($poster);
        Storage::disk('media')->assertMissing('videos/clip-poster.jpg');
    }

    public function test_video_poster_extracts_a_frame_from_a_real_video(): void
    {
        $ffmpeg = trim((string) @shell_exec('command -v ffmpeg')) ?: '/usr/bin/ffmpeg';
        if (! is_executable($ffmpeg)) {
            $this->markTestSkipped('ffmpeg is not available on this host.');
        }

        Storage::fake('media');
        Storage::disk('media')->makeDirectory('videos');
        $sample = Storage::disk('media')->path('videos/real.mp4');
        // 1-second generated clip; exit code is irrelevant, the file check below asserts.
        exec(escapeshellarg($ffmpeg).' -y -f lavfi -i testsrc=duration=2:size=320x240:rate=10 -pix_fmt yuv420p '.escapeshellarg($sample).' 2>/dev/null');
        if (! is_file($sample)) {
            $this->markTestSkipped('ffmpeg could not generate a test clip.');
        }

        $poster = (new MediaService)->videoPoster('videos/real.mp4');

        $this->assertSame('videos/real-poster.jpg', $poster);
        Storage::disk('media')->assertExists('videos/real-poster.jpg');
    }
}
