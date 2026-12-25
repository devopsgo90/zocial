<?php

namespace Tests\Feature;

use App\Http\Resources\PostMediumResource;
use App\Models\Conversation;
use App\Models\Friendship;
use App\Models\Post;
use App\Models\PostMedium;
use App\Models\User;
use App\Services\FeedService;
use App\Services\FriendService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Phase 11 — performance (TASK-154/155/157): query budget + latency for the
 * feed, cache behaviour and invalidation, WebP variant pipeline.
 */
class PerformanceTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $attrs = []): User
    {
        return User::factory()->create(['email_verified_at' => now(), 'is_active' => true] + $attrs);
    }

    /** @return array{queries: int, ms: float, sql: array<int,string>} */
    private function measure(callable $fn): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $start = microtime(true);
        $fn();
        $ms = (microtime(true) - $start) * 1000;
        $sql = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();
        DB::flushQueryLog();

        return ['queries' => count($sql), 'ms' => $ms, 'sql' => $sql];
    }

    /* ---------------- TASK-154: feed query budget + latency ---------------- */

    public function test_feed_query_count_and_latency(): void
    {
        $me = $this->user();
        $friend = $this->user();
        Friendship::create([
            'sender_id' => $me->id, 'receiver_id' => $friend->id,
            'status' => 'accepted', 'accepted_at' => now(),
        ]);
        Cache::forget("zocial:friends:{$me->id}");
        Post::factory()->count(60)->create(['user_id' => $friend->id, 'visibility' => 'public']);

        $m = $this->measure(function () use ($me) {
            $page = app(FeedService::class)->forUser($me)->items();
            \App\Http\Resources\PostResource::collection($page)->resolve(request());
        });

        // one cursor page: feed query + eager (author, media, group, shared) + badge counts = constant
        $this->assertLessThanOrEqual(15, $m['queries'], "feed issued {$m['queries']} queries");
        $this->assertLessThan(50, $m['ms'], sprintf('feed took %.1fms (>50ms budget)', $m['ms']));
    }

    public function test_feed_page_uses_cursor_pagination(): void
    {
        $me = $this->user();
        Post::factory()->count(15)->create(['user_id' => $me->id, 'visibility' => 'public']);

        $props = $this->actingAs($me)->get('/feed')->assertOk()->viewData()['page']['props'];
        $this->assertArrayHasKey('next_cursor', $props['posts']);
    }

    /* ---------------- TASK-155: caching + invalidation ---------------- */

    public function test_friend_list_cached_and_invalidated_by_service(): void
    {
        $me = $this->user();
        $other = $this->user();

        $fresh = User::find($me->id);
        $this->assertGreaterThan(0, $this->measure(fn () => $fresh->friendIds())['queries']);
        $this->assertSame(0, $this->measure(fn () => $fresh->friendIds())['queries'], 'cache must answer the repeat call');

        app(FriendService::class)->send($me, $other);
        $f = Friendship::firstWhere('sender_id', $me->id);
        app(FriendService::class)->accept($other, $f->fresh());

        $this->assertContains($other->id, $this->userById($me->id)->friendIds());
    }

    private function userById(int $id): User
    {
        return User::find($id);
    }

    public function test_badge_counts_cached_but_fresh_after_new_message(): void
    {
        $me = $this->user();
        $them = $this->user();

        $this->actingAs($me)->getJson('/notifications/count')->assertOk()->assertJsonPath('messages', 0);

        $m = $this->measure(fn () => $this->actingAs($me)->getJson('/notifications/count')->assertOk());
        $this->assertSame(0, $m['queries'], 'repeat badge poll must be pure cache hits');

        // incoming DM (what MessageController::dispatch does: create + forget badge)
        $conv = Conversation::oneToOne($them, $me);
        $conv->messages()->create(['conversation_id' => $conv->id, 'sender_id' => $them->id, 'body' => 'ping']);
        Cache::forget("zocial:badge:msg:{$me->id}");

        $this->actingAs($me)->getJson('/notifications/count')->assertOk()->assertJsonPath('messages', 1);
    }

    public function test_profile_stats_cached_and_flushed_on_new_post(): void
    {
        $me = $this->user();

        $this->actingAs($me)->get('/u/'.$me->username)->assertOk();
        $this->assertNotNull(Cache::get("zocial:profile:stats:{$me->id}"), 'stats cached after profile view');

        $m = $this->measure(fn () => $this->actingAs($me)->get('/u/'.$me->username)->assertOk());
        $statCounts = array_filter($m['sql'], fn ($q) => str_contains($q, 'count(*)') && str_contains($q, 'from "posts"'));
        $this->assertCount(0, $statCounts, 'posts_count aggregate must not re-run');

        $this->actingAs($me)->post('/posts', ['content' => 'fresh', 'visibility' => 'public'])->assertSessionHasNoErrors();
        $this->assertNull(Cache::get("zocial:profile:stats:{$me->id}"), 'stats invalidated on post create');
    }

    public function test_cache_hit_miss_counters_tracked(): void
    {
        $me = $this->user();
        $beforeHits = (int) Cache::get('zocial:cache:hits', 0);
        $beforeMisses = (int) Cache::get('zocial:cache:misses', 0);

        $this->userById($me->id)->friendIds();
        $this->userById($me->id)->friendIds();

        $this->assertGreaterThan($beforeMisses, (int) Cache::get('zocial:cache:misses'));
        $this->assertGreaterThan($beforeHits, (int) Cache::get('zocial:cache:hits'));
    }

    /* ---------------- TASK-157: image pipeline ---------------- */

    public function test_photo_converts_to_webp_with_width_variants(): void
    {
        $me = $this->user();

        $img = imagecreatetruecolor(2000, 1200);
        imagefill($img, 0, 0, imagecolorallocate($img, 10, 120, 220));
        $path = tempnam(sys_get_temp_dir(), 'zocial-big').'.png';
        imagepng($img, $path);
        imagedestroy($img);

        $this->actingAs($me)->post('/posts', [
            'content' => 'big',
            'visibility' => 'public',
            'photos' => [new UploadedFile($path, 'big.png', 'image/png', null, true)],
        ])->assertSessionHasNoErrors();

        $medium = PostMedium::first();
        $this->assertStringEndsWith('.webp', $medium->file_path);
        $this->assertSame('image/webp', $medium->mime_type);

        $variants = (array) $medium->variants;
        foreach (['1200', '600', '150'] as $w) {
            $this->assertArrayHasKey($w, $variants, "variant {$w} generated");
            $this->assertTrue(Storage::disk('media')->exists($variants[$w]), "variant {$w} on disk");
        }
        $this->assertSame($variants['600'], $medium->thumbnail_path);

        // full image capped at max display width (1600)
        [$w] = getimagesize(Storage::disk('media')->path($medium->file_path));
        $this->assertLessThanOrEqual(1600, $w);

        // resource exposes variant URLs for <img srcSet>
        $payload = (new PostMediumResource($medium))->toArray(request());
        $this->assertArrayHasKey('600', $payload['variants']);
        $this->assertStringContainsString('/media/', $payload['variants']['600']);
    }
}
