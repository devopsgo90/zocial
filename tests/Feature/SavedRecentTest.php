<?php

namespace Tests\Feature;

use App\Models\Friendship;
use App\Models\Post;
use App\Models\User;
use App\Services\RecentViewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * S1 (TASK-271..273): Saved + Recent on the user site.
 *
 * Redis holds the recent-view sets; tests wipe the keys they could touch
 * (RefreshDatabase restarts id sequences, so ids are predictable).
 */
class SavedRecentTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->me = User::factory()->create(['email_verified_at' => now()]);
        $this->other = User::factory()->create(['email_verified_at' => now()]);

        foreach (range(1, 20) as $i) {
            try {
                Redis::del("zocial:recent:{$i}");
            } catch (\Throwable) {
                // redis unavailable in this env — tests using it skip below
            }
        }
    }

    private function makePost(?User $author = null, string $moderation = 'approved', string $visibility = 'public'): Post
    {
        $post = Post::factory()->for(($author ?? $this->other), 'user')->create(['visibility' => $visibility]);
        $post->forceFill(['moderation_status' => $moderation])->save();

        return $post;
    }

    // ---- TASK-271: toggle -------------------------------------------------

    public function test_save_toggle_creates_and_removes_the_bookmark(): void
    {
        $post = $this->makePost();

        $this->actingAs($this->me)
            ->postJson("/posts/{$post->id}/save")
            ->assertOk()
            ->assertJson(['saved' => true, 'savers_count' => 1]);
        $this->assertDatabaseHas('post_saves', ['user_id' => $this->me->id, 'post_id' => $post->id]);

        $this->actingAs($this->me)->postJson("/posts/{$post->id}/save")
            ->assertOk()->assertJson(['saved' => false, 'savers_count' => 0]);
        $this->assertDatabaseMissing('post_saves', ['user_id' => $this->me->id, 'post_id' => $post->id]);
    }

    public function test_feed_resource_reports_saved_by_me(): void
    {
        $post = $this->makePost();
        $this->actingAs($this->me)->postJson("/posts/{$post->id}/save");

        // The author's post reaches my feed once the friendship is ACCEPTED
        // (the feed reads the Friendship graph, not a raw pivot insert).
        Friendship::create([
            'sender_id' => $this->me->id,
            'receiver_id' => $this->other->id,
            'status' => Friendship::STATUS_ACCEPTED,
            'accepted_at' => now(),
        ]);

        $mine = $this->inertiaPage($this->actingAs($this->me)->get('/feed'));
        $this->assertSame(true, $this->findSavedFlag($mine['props']['posts']['data'] ?? [], $post->id));

        $theirs = $this->inertiaPage($this->actingAs($this->other)->get('/feed'));
        $this->assertSame(false, $this->findSavedFlag($theirs['props']['posts']['data'] ?? [], $post->id));
    }

    public function test_cannot_save_a_post_you_cannot_view(): void
    {
        // Friends-only post of a stranger → view policy fails.
        $post = $this->makePost(author: $this->other, visibility: 'friends');

        $res = $this->actingAs($this->me)->postJson("/posts/{$post->id}/save");
        $this->assertTrue(in_array($res->getStatusCode(), [403, 404], true), 'got '.$res->getStatusCode());
        $this->assertDatabaseMissing('post_saves', ['user_id' => $this->me->id, 'post_id' => $post->id]);
    }

    public function test_guests_are_redirected_from_all_save_routes(): void
    {
        $post = $this->makePost();

        $this->post("/posts/{$post->id}/save")->assertRedirect('/auth/login');
        $this->get('/saved')->assertRedirect('/auth/login');
        $this->get('/recent')->assertRedirect('/auth/login');
    }

    // ---- TASK-272: /saved -------------------------------------------------

    public function test_saved_page_lists_newest_save_first_and_paginates_shape(): void
    {
        $p1 = $this->makePost();
        $p2 = $this->makePost();

        $this->actingAs($this->me)->postJson("/posts/{$p1->id}/save");
        $this->travel(5)->minutes();
        $this->actingAs($this->me)->postJson("/posts/{$p2->id}/save");

        $res = $this->actingAs($this->me)->get('/saved')->assertOk();
        $page = $this->inertiaPage($res);

        $ids = array_column($page['props']['posts']['data'], 'id');
        $this->assertSame([$p2->id, $p1->id], $ids);
        $this->assertSame(2, $page['props']['posts']['total']);
    }

    public function test_saved_page_drops_posts_that_went_hidden(): void
    {
        $post = $this->makePost();
        $this->actingAs($this->me)->postJson("/posts/{$post->id}/save");

        // Owner-side moderation hides it afterwards.
        $post->forceFill(['moderation_status' => 'flagged'])->save();

        $page = $this->inertiaPage($this->actingAs($this->me)->get('/saved')->assertOk());
        $this->assertSame([], array_column($page['props']['posts']['data'], 'id'));
        $this->assertSame(0, $page['props']['posts']['total']);
    }

    // ---- TASK-273: recent -------------------------------------------------

    public function test_viewing_a_post_records_it_and_orders_newest_first(): void
    {
        $p1 = $this->makePost();
        $p2 = $this->makePost();

        $this->actingAs($this->me)->get("/posts/{$p1->id}")->assertOk();
        $this->travel(2)->minutes();
        $this->actingAs($this->me)->get("/posts/{$p2->id}")->assertOk();
        // Re-reading bumps, never duplicates.
        $this->travel(2)->minutes();
        $this->actingAs($this->me)->get("/posts/{$p1->id}")->assertOk();

        $page = $this->inertiaPage($this->actingAs($this->me)->get('/recent')->assertOk());
        $ids = array_column($page['props']['posts']['data'], 'id');
        $this->assertSame([$p1->id, $p2->id], $ids);
        $this->assertCount(2, array_unique($ids));

        $row = $page['props']['posts']['data'][0];
        $this->assertArrayHasKey('viewed_at', $row);
        $this->assertNotNull($row['viewed_at']);
    }

    public function test_recent_history_is_per_user_and_prunes_invisible_posts(): void
    {
        $post = $this->makePost();
        $this->actingAs($this->me)->get("/posts/{$post->id}")->assertOk();

        // The other user has their own (empty) history.
        $page = $this->inertiaPage($this->actingAs($this->other)->get('/recent')->assertOk());
        $this->assertSame([], array_column($page['props']['posts']['data'], 'id'));

        // After the post goes hidden it vanishes from MY history too.
        $post->forceFill(['moderation_status' => 'removed'])->save();
        $page = $this->inertiaPage($this->actingAs($this->me)->get('/recent')->assertOk());
        $this->assertSame([], array_column($page['props']['posts']['data'], 'id'));

        // …and the id was pruned from the set.
        $this->assertSame([], Redis::zrange("zocial:recent:{$this->me->id}", 0, -1));
    }

    public function test_redis_outage_degrades_silently(): void
    {
        Redis::shouldReceive('zadd')->andThrow(new \RedisException('down'));
        Redis::shouldReceive('zremrangebyrank')->andReturn(0);
        Redis::shouldReceive('expire')->andReturn(true);
        Redis::shouldReceive('zrevrange')->andThrow(new \RedisException('down'));

        $post = $this->makePost();

        // Detail view still succeeds…
        $this->actingAs($this->me)->get("/posts/{$post->id}")->assertOk();
        // …and /recent renders an empty list instead of a 500.
        $page = $this->inertiaPage($this->actingAs($this->me)->get('/recent')->assertOk());
        $this->assertSame([], array_column($page['props']['posts']['data'], 'id'));
    }

    public function test_history_cap_keeps_the_most_recent_entries(): void
    {
        $ids = [];

        for ($i = 0; $i < 52; $i++) {
            $post = $this->makePost();
            $ids[] = $post->id;
            app(RecentViewService::class)->record($this->me, $post);
        }

        $recent = app(RecentViewService::class);
        $tracked = $recent->recentIds($this->me, 100);

        $this->assertCount(RecentViewService::RECENT_LIMIT, $tracked);
        // Oldest two were evicted; newest is first.
        $this->assertSame($ids[51], $tracked[0]);
        $this->assertNotContains($ids[0], $tracked);
        $this->assertNotContains($ids[1], $tracked);
    }

    private function findSavedFlag(array $rows, int $postId): ?bool
    {
        foreach ($rows as $row) {
            if ($row['id'] === $postId) {
                return (bool) ($row['saved_by_me'] ?? null);
            }
        }

        return null;
    }

    /** Decode the Inertia data-page JSON from a full-page response. */
    private function inertiaPage(TestResponse $res): array
    {
        preg_match('/<script[^>]*data-page="app"[^>]*>(.*?)<\/script>/s', (string) $res->getContent(), $m);
        $this->assertNotEmpty($m[1] ?? '', 'no Inertia payload in response');

        return json_decode(html_entity_decode($m[1], ENT_QUOTES), true, 512, JSON_THROW_ON_ERROR);
    }
}
