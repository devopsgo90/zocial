<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\ContentModeration;
use App\Models\Post;
use App\Models\User;
use App\Notifications\ModerationStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Owner policy (2026-12-26): non-sensitive content is simply published.
 * No notification is sent to the author AND none to the admin for a clean
 * auto-approval — new posts, comments, and clean re-submissions after an
 * edit. Notifications remain ONLY for problem outcomes (flagged/rejected/
 * removed) and for human owner decisions from the Moderation Center.
 */
class ModerationSilentPublishTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    private function user(string $username): User
    {
        return User::factory()->create(['email_verified_at' => now(), 'username' => $username]);
    }

    private function postFor(string $content): Post
    {
        return Post::withoutGlobalScope(Post::GLOBAL_SCOPE)->where('content', $content)->firstOrFail();
    }

    public function test_clean_post_notifies_nobody(): void
    {
        $me = $this->user('cleanauthor');

        $this->actingAs($me)->post('/posts', [
            'content' => 'Nice sunset today',
            'visibility' => 'public',
        ])->assertRedirect();

        $this->assertSame('approved', $this->postFor('Nice sunset today')->moderation_status);

        Notification::assertNothingSent();
    }

    public function test_clean_comment_notifies_nobody(): void
    {
        $me = $this->user('commenter');
        $author = $this->user('postowner');

        $this->actingAs($author)->post('/posts', [
            'content' => 'A public post',
            'visibility' => 'public',
        ])->assertRedirect();

        $post = $this->postFor('A public post');

        Notification::assertNothingSent(); // clean post creation is silent

        $this->actingAs($me)->post("/posts/{$post->id}/comments", [
            'body' => 'Looks great to me',
        ])->assertRedirect();

        $comment = Comment::where('body', 'Looks great to me')->firstOrFail();
        $this->assertSame('approved', $comment->moderation_status);

        // The post author may get the ordinary comment notification, but no
        // moderation notification whatsoever for the clean comment.
        Notification::assertSentToTimes($author, ModerationStatus::class, 0);
        Notification::assertSentToTimes($me, ModerationStatus::class, 0);
    }

    public function test_edit_that_makes_content_clean_publishes_without_an_approval_notice(): void
    {
        $me = $this->user('editor');

        $this->actingAs($me)->post('/posts', [
            'content' => 'I want to kill you',
            'visibility' => 'public',
        ])->assertRedirect();

        $post = $this->postFor('I want to kill you');
        $this->assertSame('flagged', $post->moderation_status);

        // The flag itself does notify the author — exactly one notice so far.
        Notification::assertSentTo($me, ModerationStatus::class);

        $this->actingAs($me)->patch("/posts/{$post->id}", [
            'content' => 'Totally friendly text now',
            'visibility' => 'public',
        ])->assertRedirect();

        $this->assertSame('approved', $post->fresh()->moderation_status);

        // And still only the flag notice: the silent re-approval added none.
        Notification::assertSentTimes(ModerationStatus::class, 1);
    }

    public function test_owner_decision_from_the_moderation_center_still_notifies_the_author(): void
    {
        $me = $this->user('flaggedguy');

        $this->actingAs($me)->post('/posts', [
            'content' => 'I want to kill you',
            'visibility' => 'public',
        ])->assertRedirect();

        $post = $this->postFor('I want to kill you');
        $mod = ContentModeration::where('moderatable_type', Post::class)
            ->where('moderatable_id', $post->id)
            ->firstOrFail();

        Notification::assertSentTo($me, ModerationStatus::class);

        // Same order as the A4 suite: user-site actions first, then the owner
        // session on the admin host.
        $this->provisionAndLoginOwner();

        $this->admin('POST', "/moderation/{$mod->id}/approve", ['confirm' => 1, 'note' => 'context is fine'])
            ->assertRedirect();

        // The author gets a second notice for the human decision.
        Notification::assertSentTimes(ModerationStatus::class, 2);
        $this->assertSame('approved', $post->fresh()->moderation_status);
    }

    private function provisionAndLoginOwner(): void
    {
        $this->artisan('zocial:owner:provision', [
            '--email' => 'owner@example.com',
            '--name' => 'Portal Owner',
            '--password' => 'correct-horse-battery',
            '--without-2fa' => true,
        ])->assertExitCode(0);

        $this->call('POST', 'http://'.config('admin.domain').'/login', [
            'email' => 'owner@example.com',
            'password' => 'correct-horse-battery',
        ])->assertRedirect('/dashboard');
    }

    private function admin(string $method, string $path, array $data = []): TestResponse
    {
        return $this->call($method, 'http://'.config('admin.domain').$path, $data);
    }
}
