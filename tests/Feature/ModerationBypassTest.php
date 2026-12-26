<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\ContentModeration;
use App\Models\Group;
use App\Models\Like;
use App\Models\Post;
use App\Models\Share;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * TASK-260 — moderation bypass attempts.
 *
 * Fixture note: `moderation_status` is deliberately NOT fillable on Post and
 * Comment (state owned by the pipeline), so hidden states are applied with
 * forceFill — the same convention the A4 enforcement suite uses. Creating a
 * post through the HTTP pipeline is exercised separately in
 * tests/Feature/ModerationPipelineTest.
 *
 * Contract under test: hidden content is unreachable AND unlearnable (same
 * 404 shape as a nonexistent id for everyone but the author), no action
 * entry points survive on it (comment/like/share), read surfaces (detail,
 * feed, search, comments list) never carry its text, an approved post edited
 * into violation re-enters review instead of staying live, and the group
 * membership gate is checked before moderation state is even relevant.
 */
class ModerationBypassTest extends TestCase
{
    use RefreshDatabase;

    private User $viewer;

    private User $author;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        config([
            'moderation.external.enabled' => false,
            'moderation.image.enabled' => false,
            'app.require_email_verification' => true,
        ]);

        $this->viewer = User::factory()->create(['email_verified_at' => now()]);
        $this->author = User::factory()->create(['email_verified_at' => now()]);
        $this->viewer->friends()->attach($this->author->id);
        $this->author->friends()->attach($this->viewer->id);
    }

    private function flaggedPost(string $marker = 'hidden-bait-xyz'): Post
    {
        $post = Post::withoutGlobalScopes()->create([
            'user_id' => $this->author->id,
            'content' => "text {$marker} hidden",
            'visibility' => 'public',
            'published_at' => now()->subHour(),
        ]);
        $post->forceFill(['moderation_status' => 'flagged'])->save();

        ContentModeration::create([
            'moderatable_type' => Post::class,
            'moderatable_id' => $post->id,
            'status' => 'flagged',
            'categories' => ['violence'],
            'risk_score' => 0.9,
            'decided_by_owner' => false,
        ]);

        return $post->refresh();
    }

    public function test_hidden_post_detail_is_unreachable_and_indistinguishable(): void
    {
        $post = $this->flaggedPost();

        $this->actingAs($this->viewer)->get("/posts/{$post->id}")->assertNotFound();
        $this->actingAs($this->viewer)->get('/posts/999999')->assertNotFound();

        // The author keeps a read channel to their own flagged item (the
        // documented exception in the ModeratedContent scope, so they can see
        // the verdict) — that is by design, not a leak.
        $this->actingAs($this->author)->get("/posts/{$post->id}")->assertOk();
    }

    public function test_no_action_entry_points_survive_on_hidden_content(): void
    {
        $post = $this->flaggedPost();

        $res = $this->actingAs($this->viewer)->postJson("/posts/{$post->id}/comments", ['body' => 'reply to hidden']);
        $this->assertTrue(in_array($res->getStatusCode(), [403, 404], true), 'comment on hidden post returned '.$res->getStatusCode());
        $this->assertSame(0, Comment::withoutGlobalScopes()->where('post_id', $post->id)->count());

        $this->actingAs($this->viewer)->post("/posts/{$post->id}/like")->assertNotFound();
        $this->assertSame(0, Like::where('likeable_type', Post::class)->where('likeable_id', $post->id)->count());

        $res = $this->actingAs($this->viewer)->postJson("/posts/{$post->id}/share");
        $this->assertTrue(in_array($res->getStatusCode(), [403, 404], true), 'share on hidden post returned '.$res->getStatusCode());
        $this->assertSame(0, Share::where('post_id', $post->id)->count());
    }

    public function test_hidden_content_never_leaks_via_feed_search_or_profile(): void
    {
        $this->flaggedPost('leakmarker');

        $feed = (string) $this->actingAs($this->viewer)->get('/feed')->getContent();
        $this->assertStringNotContainsString('leakmarker', $feed);

        // The search page legitimately echoes the query string in its own
        // props, so assert on the rendered post rows (content + author), not
        // the bare term.
        $search = (string) $this->actingAs($this->viewer)->get('/search?q=leakmarker')->getContent();
        $this->assertStringNotContainsString('text leakmarker hidden', $search);

        $profile = (string) $this->actingAs($this->viewer)->get('/profile/'.$this->author->username)->getContent();
        $this->assertStringNotContainsString('leakmarker', $profile);

        // The author's own feed DOES surface their flagged item — by design
        // (the ModeratedContent scope's author exception) — but always with
        // the moderation verdict attached, never presented as approved.
        $authorFeed = (string) $this->actingAs($this->author)->get('/feed')->getContent();
        $this->assertStringContainsString('leakmarker', $authorFeed);
        $this->assertStringContainsString('"status":"flagged"', $authorFeed);
    }

    public function test_hidden_comment_leaks_nothing_on_an_approved_post(): void
    {
        $post = Post::withoutGlobalScopes()->create([
            'user_id' => $this->author->id,
            'content' => 'approved host post',
            'visibility' => 'public',
            'published_at' => now()->subDay(),
        ]);
        $post->forceFill(['moderation_status' => 'approved'])->save();

        $comment = Comment::withoutGlobalScopes()->create([
            'post_id' => $post->id,
            'user_id' => $this->author->id,
            'body' => 'secret body commentbait',
        ]);
        $comment->forceFill(['moderation_status' => 'flagged'])->save();

        $detail = (string) $this->actingAs($this->viewer)->get("/posts/{$post->id}")->getContent();
        $this->assertStringNotContainsString('commentbait', $detail);

        $list = (string) $this->actingAs($this->viewer)->getJson("/posts/{$post->id}/comments")->getContent();
        $this->assertStringNotContainsString('commentbait', $list);
    }

    public function test_editing_an_approved_post_re_enters_review(): void
    {
        $post = Post::withoutGlobalScopes()->create([
            'user_id' => $this->author->id,
            'content' => 'clean original',
            'visibility' => 'public',
            'published_at' => now()->subDay(),
        ]);
        $post->forceFill(['moderation_status' => 'approved'])->save();

        // Web form post (UpdatePostRequest) so the re-submission path runs.
        $res = $this->actingAs($this->author)
            ->patch("/posts/{$post->id}", ['content' => 'clean original. I want to kill you', 'visibility' => 'public']);

        $post->refresh();
        $status = (string) $post->moderation_status;

        // The edit must be refused outright or re-queued out of `approved`;
        // silently staying approved is the bypass this test hunts.
        $this->assertTrue(
            in_array($res->getStatusCode(), [403, 422], true) || $status !== 'approved',
            'edit kept status '.$status,
        );

        if ($status !== 'approved') {
            $this->actingAs($this->viewer)->get("/posts/{$post->id}")->assertNotFound();
            $feed = (string) $this->actingAs($this->viewer)->get('/feed')->getContent();
            $this->assertStringNotContainsString('I want to kill you', $feed);
        }
    }

    public function test_approve_then_remove_hides_from_every_surface_at_once(): void
    {
        $post = $this->flaggedPost();
        $post->forceFill(['moderation_status' => 'approved'])->save();
        $post->moderation->forceFill(['status' => 'approved'])->save();

        $this->actingAs($this->viewer)->get("/posts/{$post->id}")->assertOk();

        // Owner "remove published content" path.
        $post->forceFill(['moderation_status' => 'removed'])->save();
        $post->moderation->forceFill(['status' => 'removed'])->save();

        $this->actingAs($this->viewer)->get("/posts/{$post->id}")->assertNotFound();
        $feed = (string) $this->actingAs($this->viewer)->get('/feed')->getContent();
        $this->assertStringNotContainsString('hidden-bait-xyz', $feed);
    }

    public function test_group_membership_gate_precedes_moderation(): void
    {
        $group = Group::create([
            'name' => 'Bypass club',
            'slug' => 'bypass-club',
            'creator_id' => $this->author->id,
            'privacy' => Group::PRIVACY_PRIVATE,
        ]);

        $post = Post::withoutGlobalScopes()->create([
            'user_id' => $this->author->id,
            'group_id' => $group->id,
            'content' => 'group-only secret',
            'visibility' => 'public',
            'published_at' => now()->subHour(),
        ]);
        $post->forceFill(['moderation_status' => 'approved'])->save();

        // The viewer is a friend but not a member of the private group:
        // the membership policy denies with 403 (a deliberate signal that
        // the group exists) while moderation hides with an indistinguishable
        // 404 — both are refusals, neither renders the content.
        $this->actingAs($this->viewer)->get("/posts/{$post->id}")->assertForbidden();
        $search = (string) $this->actingAs($this->viewer)->get('/search?q=group-only')->getContent();
        $this->assertStringNotContainsString('group-only secret', $search);

        // A stranger is refused too (403 or 404 both acceptable here).
        $stranger = User::factory()->create(['email_verified_at' => now()]);
        $res = $this->actingAs($stranger)->get("/posts/{$post->id}");
        $this->assertTrue(in_array($res->getStatusCode(), [403, 404], true), 'stranger got '.$res->getStatusCode());

        // And the approved group post is still readable by the creator.
        $this->actingAs($this->author)->get("/posts/{$post->id}")->assertOk();
    }
}
