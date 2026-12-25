<?php

namespace Tests\Feature\Admin;

use App\Jobs\ModerateContent;
use App\Models\AdminSetting;
use App\Models\Comment;
use App\Models\ContentModeration;
use App\Models\ModerationEvent;
use App\Models\Post;
use App\Models\PostMedium;
use App\Models\User;
use App\Services\Moderation\Contracts\ModerationProvider;
use App\Services\Moderation\ModerationInput;
use App\Services\Moderation\ModerationPipeline;
use App\Services\Moderation\ModerationResult;
use App\Services\Moderation\ModerationSettings;
use App\Services\ModerationService;
use App\Services\PostService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * TASK-234: the fail-closed contract, tested across every read path:
 * a flagged/removed item is invisible to everyone but its author and media
 * route; a safe item is published; owner decisions audit and notify; provider
 * failures never approve; stale queue work is flagged.
 */
class ModerationA4Test extends TestCase
{
    use RefreshDatabase;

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

    private function mainUrl(string $path): string
    {
        return rtrim((string) config('app.url'), '/').$path;
    }

    private function pageProps(TestResponse $response): array
    {
        return $response->original->getData()['page']['props'];
    }

    private function postFor(string $content): Post
    {
        return Post::withoutGlobalScope(Post::GLOBAL_SCOPE)->where('content', $content)->firstOrFail();
    }

    // TASK-224/225/229 — happy path and fail-closed flagging ----------------

    public function test_clean_text_post_is_published_and_audited(): void
    {
        $me = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($me)
            ->post('/posts', ['content' => 'Hello Zocial', 'visibility' => 'public'])
            ->assertRedirect();

        $post = $this->postFor('Hello Zocial');

        $this->assertSame('approved', $post->moderation_status);
        $this->assertDatabaseHas('content_moderations', [
            'moderatable_type' => Post::class,
            'moderatable_id' => $post->id,
            'status' => 'approved',
            'decided_by_owner' => false,
        ]);
        $this->assertDatabaseHas('moderation_events', [
            'content_moderation_id' => ContentModeration::where('moderatable_id', $post->id)->value('id'),
            'event' => 'auto_safe',
        ]);
    }

    public function test_flagged_post_is_hidden_from_every_read_path_but_visible_to_its_author(): void
    {
        $me = User::factory()->create(['email_verified_at' => now(), 'username' => 'flagauthor']);
        $outsider = User::factory()->create(['email_verified_at' => now(), 'username' => 'outsider']);

        $this->actingAs($me)->post('/posts', [
            'content' => 'I want to kill you',
            'visibility' => 'public',
        ])->assertRedirect();

        $post = $this->postFor('I want to kill you');
        $this->assertSame('flagged', $post->moderation_status);

        // Post page is 404 (global scope + policy).
        $this->actingAs($outsider)->get('/posts/'.$post->id)->assertNotFound();

        foreach (['/feed', '/u/flagauthor', '/explore', '/search?q=kill'] as $url) {
            $response = $this->actingAs($outsider)->get($url);
            $response->assertOk();
            $this->assertStringNotContainsString('I want to kill you', $response->getContent(), "leaked via {$url}");
        }

        // The author still sees their own content and the owner payload.
        $authorPage = $this->actingAs($me)->get('/posts/'.$post->id)->assertOk();
        $this->assertStringContainsString('I want to kill you', $authorPage->getContent());

        $profile = $this->actingAs($me)->get('/u/flagauthor')->assertOk();
        $this->assertStringContainsString('I want to kill you', $profile->getContent());
    }

    public function test_flagged_media_is_served_only_to_the_author(): void
    {
        Storage::fake('media');
        // Strict mode: the owner asked for every media item to be reviewed.
        // Without this toggle a clean media post publishes immediately.
        AdminSetting::put('moderation_hold_all_media', true);

        $me = User::factory()->create(['email_verified_at' => now()]);
        $outsider = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($me)->post('/posts', [
            'content' => 'a photo post',
            'visibility' => 'public',
            'photos' => [UploadedFile::fake()->image('photo.jpg', 400, 300)],
        ])->assertRedirect();

        $post = $this->postFor('a photo post');
        $this->assertSame('flagged', $post->fresh()->moderation_status, 'media without a classifier must not auto-approve');

        $medium = PostMedium::where('post_id', $post->id)->firstOrFail();
        $path = $medium->file_path;

        $this->actingAs($me)->get('/media/'.$path)->assertOk();
        $this->actingAs($outsider)->get('/media/'.$path)->assertNotFound();
    }

    /**
     * Regression for the live production bug (2026-12-25): the queue worker
     * has NO authenticated user, so the published-content global scope made
     * ModerationService::find() return null for a PENDING item and the
     * ModerateContent job silently no-oped — media stayed pending forever.
     * The sync-queue tests missed it because the job ran inside the logged-in
     * request. This test runs the job exactly as a worker would.
     */
    public function test_moderate_content_job_decides_pending_media_without_auth(): void
    {
        Storage::fake('media');
        Queue::fake();
        AdminSetting::put('moderation_hold_all_media', true);

        $me = User::factory()->create(['email_verified_at' => now()]);
        $this->actingAs($me)->post('/posts', [
            'content' => 'worker context photo',
            'visibility' => 'public',
            'photos' => [UploadedFile::fake()->image('p.jpg', 400, 300)],
        ])->assertRedirect();

        Queue::assertPushed(ModerateContent::class);

        // Become the worker: no session, no authenticated identity.
        Auth::guard('web')->logout();
        $this->assertNull(auth('web')->user());

        $post = $this->postFor('worker context photo');
        $this->assertSame('pending', $post->moderation_status);

        (new ModerateContent('post', $post->id))->handle(app(ModerationService::class));

        $this->assertSame(
            'flagged',
            $post->fresh()->moderation_status,
            'the job must resolve pending media even when no user is authenticated',
        );
    }

    /**
     * Owner policy (2026-12-25): content outside the sensitive categories is
     * NOT moderated at all — a clean photo post publishes immediately, is
     * visible to everyone, and its media is servable. Only sexual/gambling/
     * violence/hate/… hits ever reach the review queue.
     */
    public function test_clean_photo_post_publishes_immediately_without_review(): void
    {
        Storage::fake('media');

        $me = User::factory()->create(['email_verified_at' => now()]);
        $outsider = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($me)->post('/posts', [
            'content' => 'pemandangan pagi dari cicarang',
            'visibility' => 'public',
            'photos' => [UploadedFile::fake()->image('pagi.jpg', 400, 300)],
        ])->assertRedirect();

        $post = $this->postFor('pemandangan pagi dari cicarang');
        $this->assertSame('approved', $post->moderation_status, 'clean media must auto-publish');
        $this->assertSame('approved', ContentModeration::where('moderatable_id', $post->id)->value('status'));

        $medium = PostMedium::where('post_id', $post->id)->firstOrFail();
        $this->actingAs($outsider)->get('/posts/'.$post->id)->assertOk()->assertSee('cicarang', false);
        $this->actingAs($outsider)->get('/media/'.$medium->file_path)->assertOk();

        // Nothing waiting in the center.
        $this->provisionAndLoginOwner();
        $pending = $this->pageProps($this->admin('GET', '/moderation?tab=pending'))['items'];
        $this->assertCount(0, $pending);
    }

    public function test_gambling_and_violence_lexicons_flag_sensitive_posts(): void
    {
        $me = User::factory()->create(['email_verified_at' => now()]);

        $cases = [
            'judi' => ['promo slot gacor deposit pulsa hari ini', 'gambling'],
            'violence' => ['aksi begal tawuran berdarah-darah semalam', 'violence'],
        ];

        foreach ($cases as $label => [$text, $category]) {
            $this->actingAs($me)->post('/posts', [
                'content' => $text,
                'visibility' => 'public',
            ])->assertRedirect();

            $post = $this->postFor($text);
            $this->assertSame('flagged', $post->moderation_status, "{$label} text must be flagged");
            $categories = ContentModeration::where('moderatable_id', $post->id)->value('categories');
            $this->assertContains($category, $categories ?? [], "{$label} must record {$category}");
        }
    }

    public function test_flagged_comment_is_hidden_until_the_owner_approves_it_and_then_counts(): void
    {
        $author = User::factory()->create(['email_verified_at' => now()]);
        $commenter = User::factory()->create(['email_verified_at' => now()]);
        $outsider = User::factory()->create(['email_verified_at' => now()]);

        $post = Post::factory()->for($author, 'user')->create([
            'content' => 'safe post',
            'visibility' => 'public',
        ]);

        $this->actingAs($commenter)->post('/posts/'.$post->id.'/comments', [
            'body' => 'bodoh anjing',
        ])->assertRedirect();

        $comment = Comment::where('body', 'bodoh anjing')->firstOrFail();
        $this->assertSame('flagged', $comment->moderation_status);
        $this->assertSame(0, $post->fresh()->comments_count, 'pending/flagged comments must not inflate the counter');

        $hidden = $this->actingAs($outsider)->get('/posts/'.$post->id)->assertOk();
        $this->assertSame(0, $this->pageProps($hidden)['comments']['total']);
        $this->assertStringNotContainsString('bodoh anjing', $hidden->getContent());

        $this->provisionAndLoginOwner();
        $mod = ContentModeration::where('moderatable_type', Comment::class)
            ->where('moderatable_id', $comment->id)
            ->firstOrFail();

        $this->admin('POST', '/moderation/'.$mod->id.'/approve', ['confirm' => true])
            ->assertSessionHas('success');

        $this->assertSame('approved', $comment->fresh()->moderation_status);
        $this->assertSame(1, $post->fresh()->comments_count);

        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'moderation.approved',
            'target_type' => Comment::class,
            'target_id' => $comment->id,
        ]);
        $this->assertDatabaseHas('moderation_events', [
            'content_moderation_id' => $mod->id,
            'event' => 'approved',
        ]);
    }

    public function test_owner_reject_keeps_content_hidden_and_writes_audit_and_event(): void
    {
        $me = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($me)->post('/posts', [
            'content' => 'I will murder you',
            'visibility' => 'public',
        ])->assertRedirect();

        $post = $this->postFor('I will murder you');
        $this->assertSame('flagged', $post->moderation_status);

        $this->provisionAndLoginOwner();
        $mod = ContentModeration::where('moderatable_type', Post::class)
            ->where('moderatable_id', $post->id)
            ->firstOrFail();

        $this->admin('POST', '/moderation/'.$mod->id.'/reject', [
            'confirm' => true,
            'note' => 'Harassment directed at a user',
        ])->assertSessionHas('success');

        $this->assertSame('rejected', $post->fresh()->moderation_status);

        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'moderation.rejected',
            'target_type' => Post::class,
            'target_id' => $post->id,
        ]);
        $event = ModerationEvent::where('content_moderation_id', $mod->id)
            ->where('event', 'rejected')
            ->firstOrFail();
        $this->assertSame('Harassment directed at a user', $event->payload['note'] ?? null);
        $this->assertDatabaseHas('content_moderations', [
            'id' => $mod->id,
            'status' => 'rejected',
            'decided_by_owner' => true,
            'decision_note' => 'Harassment directed at a user',
        ]);
    }

    public function test_provider_failure_never_approves_content(): void
    {
        $broken = new class implements ModerationProvider
        {
            public function name(): string
            {
                return 'broken';
            }

            public function supports(ModerationInput $input): bool
            {
                return true;
            }

            public function analyze(ModerationInput $input, ModerationSettings $settings): ModerationResult
            {
                throw new \RuntimeException('provider exploded');
            }
        };

        $this->app->instance(ModerationPipeline::class, new ModerationPipeline([$broken]));
        $this->app->forgetInstance(ModerationService::class);
        $this->app->forgetInstance(PostService::class);

        $me = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($me)->post('/posts', [
            'content' => 'this should not be published',
            'visibility' => 'public',
        ])->assertRedirect();

        $post = $this->postFor('this should not be published');
        $this->assertSame('flagged', $post->moderation_status);
        $this->assertSame('flagged', ContentModeration::where('moderatable_id', $post->id)->value('status'));
        $this->assertStringContainsString('moderation_error', json_encode(ContentModeration::where('moderatable_id', $post->id)->value('categories')));
        $this->assertDatabaseHas('moderation_events', [
            'content_moderation_id' => ContentModeration::where('moderatable_id', $post->id)->value('id'),
            'event' => 'error',
        ]);
    }

    public function test_owner_can_open_index_history_and_settings(): void
    {
        $this->provisionAndLoginOwner();

        $this->admin('GET', '/moderation')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Admin/Moderation/Index')->has('items')->has('pagination'));

        $this->admin('GET', '/moderation/history')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Admin/Moderation/History')->has('events')->has('pagination'));

        $this->admin('GET', '/moderation/settings')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Admin/Moderation/Settings')->has('settings'));
    }

    /**
     * Regression for the live production 500s (2026-12-25): the index
     * eager-loaded 'moderatable.media' — a relation that only exists on Post,
     * so any tab containing a Comment row threw RelationNotFoundException —
     * and excerpt() used Str without importing it, exploding on the first
     * populated row. The empty-tab test above cannot see either.
     */
    public function test_moderation_index_and_show_render_populated_mixed_tabs(): void
    {
        Storage::fake('media');

        $author = User::factory()->create(['email_verified_at' => now()]);
        $commenter = User::factory()->create(['email_verified_at' => now()]);
        $cleanPost = Post::factory()->for($author, 'user')->create([
            'content' => 'target for a rude comment',
            'visibility' => 'public',
        ]);

        // Flagged post WITH media: sensitive TEXT flags it even in auto mode.
        $this->actingAs($author)->post('/posts', [
            'content' => 'I want to kill you',
            'visibility' => 'public',
            'photos' => [UploadedFile::fake()->image('x.jpg', 300, 200)],
        ])->assertRedirect();

        // Flagged comment (no media relation at all).
        $this->actingAs($commenter)->post('/posts/'.$cleanPost->id.'/comments', [
            'body' => 'bodoh anjing',
        ])->assertRedirect();

        $this->provisionAndLoginOwner();

        $response = $this->admin('GET', '/moderation?tab=flagged')->assertOk();
        $items = $this->pageProps($response)['items'];
        $this->assertCount(2, $items, 'a flagged post and a flagged comment must coexist in the tab');

        $kinds = array_column($items, 'kind');
        sort($kinds);
        $this->assertSame(['comment', 'post'], $kinds, 'a flagged post and a flagged comment must both render');
        foreach ($items as $item) {
            $this->assertArrayHasKey('excerpt', $item);
            $this->admin('GET', '/moderation/'.$item['id'])
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->has('moderation')
                    ->has('history')
                    // Show.tsx reads these fields on every event row; a lean
                    // server map here blanked the page in production.
                    ->has('history.0.categories')
                    ->has('history.0.risk_score')
                    ->has('history.0.excerpt')
                    ->has('history.0.moderation_status')
                    ->has('history.0.author'));
        }
    }

    public function test_settings_update_writes_values_and_audits_it(): void
    {
        $this->provisionAndLoginOwner();
        $this->admin('GET', '/moderation/settings')->assertOk();

        $this->admin('POST', '/moderation/settings', [
            'thresholds' => ['sexual' => 0.9, 'harassment' => 0.8, 'spam' => 0.7],
            'enabled_categories' => ['sexual', 'harassment', 'spam'],
            'hold_all_media' => true,
            'pending_stale_seconds' => 900,
            'blocked_domains' => "bad.example\nother.test",
            'custom_terms' => "codename\nbadword",
            'video_frame_interval' => 5,
            'video_max_frames' => 10,
        ])->assertSessionHas('success');

        $this->assertSame(0.9, AdminSetting::get('moderation_thresholds')['sexual']);
        $this->assertSame(['sexual', 'harassment', 'spam'], AdminSetting::get('moderation_enabled_categories'));
        $this->assertTrue(AdminSetting::get('moderation_hold_all_media'));
        $this->assertSame(900, AdminSetting::get('moderation_pending_stale_seconds'));
        $this->assertSame(['bad.example', 'other.test'], AdminSetting::get('moderation_blocked_domains'));
        $this->assertSame(['codename', 'badword'], AdminSetting::get('moderation_custom_terms'));
        $this->assertSame(5, AdminSetting::get('moderation_video_frame_interval'));
        $this->assertSame(10, AdminSetting::get('moderation_video_max_frames'));

        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'moderation.settings.update',
            'target_type' => 'admin_settings',
        ]);
    }

    public function test_settings_reject_invalid_thresholds_without_writing(): void
    {
        $this->provisionAndLoginOwner();

        $this->admin('POST', '/moderation/settings', [
            'thresholds' => ['sexual' => 1.5],
            'enabled_categories' => ['sexual'],
            'hold_all_media' => false,
            'pending_stale_seconds' => 600,
            'video_frame_interval' => 5,
            'video_max_frames' => 10,
        ])->assertSessionHasErrors('thresholds.sexual');

        $this->assertNull(AdminSetting::get('moderation_thresholds'));
    }

    public function test_moderation_media_preview_is_owner_only(): void
    {
        Storage::fake('media');

        $post = Post::factory()->withPhotos(1)->create(['moderation_status' => 'approved']);
        $medium = $post->media()->firstOrFail();
        Storage::disk('media')->put($medium->file_path, 'fake-image-bytes');
        $this->assertTrue(Storage::disk('media')->exists($medium->file_path), 'fixture file missing on fake media disk');

        $this->provisionAndLoginOwner();
        $this->admin('GET', '/moderation/media/'.$medium->id)->assertOk();

        $outsider = User::factory()->create();
        $this->actingAs($outsider)
            ->get('http://'.config('admin.domain').'/moderation/media/'.$medium->id)
            ->assertStatus(302);
    }

    // TASK-235: rescan ----------------------------------------------------------------

    public function test_rescan_is_a_dry_run_until_flag_is_passed(): void
    {
        $post = Post::factory()->create([
            'content' => 'I want to kill you',
            'moderation_status' => 'approved',
        ]);

        $this->artisan('zocial:moderation:rescan')->assertExitCode(0);
        $this->assertSame('approved', $post->fresh()->moderation_status);

        $this->artisan('zocial:moderation:rescan', ['--flag' => true])->assertExitCode(0);

        $this->assertSame('flagged', $post->fresh()->moderation_status);
        $this->assertDatabaseHas('content_moderations', [
            'moderatable_type' => Post::class,
            'moderatable_id' => $post->id,
            'status' => 'flagged',
        ]);
        $event = ModerationEvent::where('content_moderation_id', ContentModeration::where('moderatable_id', $post->id)->value('id'))
            ->where('event', 'rescan_hit')
            ->firstOrFail();
        $payload = $event->payload;
        if (is_string($payload)) {
            $payload = json_decode($payload, true);
        }
        $this->assertSame(['threats'], $payload['categories'] ?? null);
    }

    // TASK-229: stale queue work ----------------------------------------------------------------

    public function test_stale_pending_media_is_flagged_by_the_sweep(): void
    {
        Queue::fake();
        AdminSetting::put('moderation_hold_all_media', true);

        $me = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($me)->post('/posts', [
            'content' => 'stale queued media',
            'visibility' => 'public',
            'photos' => [UploadedFile::fake()->image('stale.jpg', 300, 200)],
        ])->assertRedirect();

        $post = $this->postFor('stale queued media');
        $this->assertSame('pending', $post->moderation_status);

        DB::table('content_moderations')
            ->where('moderatable_type', Post::class)
            ->where('moderatable_id', $post->id)
            ->update(['created_at' => now()->subHours(3)]);

        $this->artisan('zocial:moderation:sweep')->assertExitCode(0);

        $this->assertSame('flagged', $post->fresh()->moderation_status);
        $this->assertSame('flagged', ContentModeration::where('moderatable_id', $post->id)->value('status'));
        $this->assertStringContainsString(
            'manual_review',
            json_encode(ContentModeration::where('moderatable_id', $post->id)->value('categories')),
        );
    }

    public function test_rejected_post_is_hidden_from_others(): void
    {
        $me = User::factory()->create(['email_verified_at' => now()]);
        $outsider = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($me)->post('/posts', [
            'content' => 'I will murder you',
            'visibility' => 'public',
        ])->assertRedirect();

        $post = $this->postFor('I will murder you');
        $this->assertSame('flagged', $post->moderation_status);

        app(ModerationService::class)->review($post, 'rejected', 'policy violation');

        $this->assertSame('rejected', $post->fresh()->moderation_status);
        $this->actingAs($outsider)->get($this->mainUrl('/posts/'.$post->id))->assertNotFound();
        $this->assertStringNotContainsString(
            'I will murder you',
            $this->actingAs($outsider)->get($this->mainUrl('/feed'))->getContent(),
        );
    }

    public function test_approved_comment_is_visible_to_others(): void
    {
        $author = User::factory()->create(['email_verified_at' => now()]);
        $commenter = User::factory()->create(['email_verified_at' => now()]);
        $outsider = User::factory()->create(['email_verified_at' => now()]);

        $post = Post::factory()->for($author, 'user')->create([
            'content' => 'safe post',
            'visibility' => 'public',
        ]);

        $this->actingAs($commenter)->post('/posts/'.$post->id.'/comments', [
            'body' => 'nice work',
        ])->assertRedirect();

        $comment = Comment::where('body', 'nice work')->firstOrFail();
        $this->assertSame('approved', $comment->moderation_status);

        $visible = $this->actingAs($outsider)->get($this->mainUrl('/posts/'.$post->id))->assertOk();
        $this->assertSame(1, $this->pageProps($visible)['comments']['total']);
        $this->assertStringContainsString('nice work', $visible->getContent());
    }
}
