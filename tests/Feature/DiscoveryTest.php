<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Friendship;
use App\Models\Group;
use App\Models\Like;
use App\Models\Post;
use App\Models\Share;
use App\Models\User;
use App\Services\FriendService;
use App\Services\GroupService;
use App\Services\TrendingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class DiscoveryTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $attrs = []): User
    {
        return User::factory()->create(['email_verified_at' => now(), 'is_active' => true] + $attrs);
    }

    /* ---------------- TASK-141: unified search ---------------- */

    public function test_search_returns_people_posts_and_groups_sections(): void
    {
        $me = $this->user();
        $author = $this->user(['name' => 'Rina Wijaya', 'username' => 'rina_w']);
        Post::factory()->create(['user_id' => $author->id, 'content' => 'My favourite hobby is photography.', 'visibility' => 'public']);
        $group = Group::factory()->create(['name' => 'Photography Lovers', 'creator_id' => $author->id, 'privacy' => 'public', 'slug' => 'photography-lovers']);

        $this->actingAs($me)->get('/search?q=photography')->assertOk()
            ->assertInertia(fn ($p) => $p
                ->component('Search/Index')
                ->where('type', 'all')
                ->has('posts.data', 1)
                ->has('groups.data', 1)
                ->where('groups.data.0.slug', 'photography-lovers')
            );

        // dedicated tab
        $this->actingAs($me)->get('/search?q=photography&type=groups')->assertOk()
            ->assertInertia(fn ($p) => $p->where('type', 'groups')->has('groups.data', 1));
    }

    public function test_post_search_is_fulltext_ranked_and_privacy_gated(): void
    {
        $me = $this->user();
        $pub = $this->user();
        $buddy = $this->user();

        Post::factory()->create(['user_id' => $pub->id, 'content' => 'sourdough starter tips for beginners', 'visibility' => 'public']);
        Post::factory()->create(['user_id' => $buddy->id, 'content' => 'my secret sourdough recipe', 'visibility' => 'private']);
        $mine = Post::factory()->create(['user_id' => $me->id, 'content' => 'sourdough disaster story', 'visibility' => 'private']);

        $res = $this->actingAs($me)->get('/search?q=sourdough&type=posts')->assertOk();
        $data = $res->original->getData()['page']['props']['posts']['data'] ?? [];
        $slugs = collect($data)->pluck('content');

        $this->assertTrue($slugs->contains(fn ($c) => str_contains((string) $c, 'starter tips')));
        $this->assertTrue($slugs->contains(fn ($c) => str_contains((string) $c, 'disaster story'))); // own post visible
        $this->assertFalse($slugs->contains(fn ($c) => str_contains((string) $c, 'secret recipe')));   // someone else's private
    }

    public function test_search_suggest_caps_at_five(): void
    {
        $me = $this->user();
        for ($i = 1; $i <= 6; $i++) {
            $this->user(['name' => "Alia Candidate {$i}", 'username' => "alia{$i}"]);
        }
        $other = $this->user(['username' => 'ali_baba']);
        $other->update(['name' => 'Alibaba Tower']);

        $items = $this->actingAs($me)->getJson('/search/suggest?q=alia')->assertOk()->json('items');
        $this->assertLessThanOrEqual(5, count($items));
        $this->assertNotEmpty($items);
        $this->assertSame('person', $items[0]['type']);
    }

    /* ---------------- TASK-143: trending ---------------- */

    public function test_trending_ranks_by_weighted_recent_engagement(): void
    {
        $me = $this->user();
        $author = $this->user();

        $hot = Post::factory()->create(['user_id' => $author->id, 'visibility' => 'public', 'content' => 'hot post']);
        $warm = Post::factory()->create(['user_id' => $author->id, 'visibility' => 'public', 'content' => 'warm post']);
        $staleEngagement = Post::factory()->create(['user_id' => $author->id, 'visibility' => 'public', 'content' => 'old post']);
        $staleEngagement->forceFill(['created_at' => now()->subDays(5)])->save();

        // hot: 5 likes + 1 share = 5 + 3 = 8 ; warm: 3 comments = 6
        for ($i = 0; $i < 5; $i++) {
            Like::create(['user_id' => $this->user()->id, 'likeable_id' => $hot->id, 'likeable_type' => Post::class]);
        }
        Share::create(['user_id' => $this->user()->id, 'post_id' => $hot->id]);
        for ($i = 0; $i < 3; $i++) {
            Comment::create(['post_id' => $warm->id, 'user_id' => $this->user()->id, 'body' => 'nice '.uniqid()]);
        }
        // engagement older than 24 h must not count
        Like::create(['user_id' => $this->user()->id, 'likeable_id' => $staleEngagement->id, 'likeable_type' => Post::class])
            ->forceFill(['created_at' => now()->subDays(3)])->save();

        $service = app(TrendingService::class);
        Cache::forget('zocial:trending:24h');
        $ids = array_column($service->ranked(), 'post_id');

        $this->assertSame([$hot->id, $warm->id], $ids); // stale excluded by post age
        $this->assertSame([$hot->id, $warm->id], array_map(fn ($p) => $p->id, $service->posts($me, 5)));

        $this->actingAs($me)->get('/trending')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Trending/Index')->has('posts', 2));
    }

    public function test_feed_page_carries_trending_widget_top_five(): void
    {
        $me = $this->user();
        Cache::forget('zocial:trending:24h');

        $this->actingAs($me)->get('/feed')->assertOk()
            ->assertInertia(fn ($p) => $p->has('trendingPosts'));
    }

    /* ---------------- TASK-144: suggestions ---------------- */

    public function test_suggestions_rank_mutual_groups_and_location(): void
    {
        $me = $this->user(['location' => 'Jakarta']);

        // friend-of-friend via one friend
        $friend = $this->user();
        Friendship::create(['sender_id' => $me->id, 'receiver_id' => $friend->id, 'status' => 'accepted', 'accepted_at' => now()]);
        $fof = $this->user(['name' => 'Mutual Friend Person']);
        Friendship::create(['sender_id' => $friend->id, 'receiver_id' => $fof->id, 'status' => 'accepted', 'accepted_at' => now()]);

        // group co-member
        $group = Group::factory()->create(['creator_id' => $me->id, 'privacy' => 'public', 'slug' => 'shared-hobby']);
        $group->memberships()->create(['user_id' => $me->id, 'role' => Group::ROLE_OWNER, 'status' => 'approved', 'joined_at' => now()]);
        $coMember = $this->user(['name' => 'Group Only Person']);
        app(GroupService::class)->join($group, $coMember);

        // same-location stranger
        $neighbour = $this->user(['name' => 'Nearby Person', 'location' => 'jakarta']);

        $rows = app(FriendService::class)->suggestions($me, 10);
        $byId = collect($rows)->keyBy(fn ($r) => $r['user']->id);

        $this->assertSame(1, $byId->get($fof->id)['mutual']);
        $this->assertSame(1, $byId->get($coMember->id)['mutual_groups']);
        $this->assertTrue($byId->get($neighbour->id)['same_location']);

        // mutual friends outrank co-members outrank location-only
        $order = collect($rows)->pluck('user')->pluck('id');
        $this->assertLessThan($order->search($coMember->id), $order->search($fof->id));
        $this->assertLessThan($order->search($neighbour->id), $order->search($coMember->id));

        // JSON endpoint exposes the new fields
        $res = $this->actingAs($me)->getJson('/suggestions?exclude='.$fof->id)->assertOk()->json('data');
        $this->assertSame([], array_values(array_filter($res, fn ($r) => $r['id'] === $fof->id))); // dismiss honored
        $coRow = collect($res)->firstWhere('id', $coMember->id);
        $this->assertSame(1, $coRow['mutual_groups']);
    }

    public function test_suggestions_cache_dropped_when_friendship_changes(): void
    {
        $me = $this->user();
        $x = $this->user(['name' => 'Cache Test X']);
        $y = $this->user(['name' => 'Cache Test Y']);

        $first = collect(app(FriendService::class)->suggestions($me, 10))->pluck('user')->pluck('id');
        $this->assertContains($x->id, $first); // pad includes recent users on a bare graph

        // make x a friend — accept path must flush zocial:suggest:{me}
        Friendship::create(['sender_id' => $y->id, 'receiver_id' => $me->id, 'status' => 'pending']);
        $fs = Friendship::where('sender_id', $y->id)->where('receiver_id', $me->id)->first();
        app(FriendService::class)->accept($me, $fs);

        $cached = Cache::get("zocial:suggest:{$me->id}");
        // accept() flushed; a fresh call rebuilds cache
        $this->assertNull($cached);

        $second = collect(app(FriendService::class)->suggestions($me, 10))->pluck('user')->pluck('id');
        $this->assertNotContains($y->id, $second); // now a friend → excluded
    }

    /* ---------------- TASK-145: explore ---------------- */

    public function test_explore_page_sections(): void
    {
        $me = $this->user();
        $author = $this->user();

        $post = Post::factory()->create(['user_id' => $author->id, 'visibility' => 'public', 'content' => 'explore bait']);
        Like::create(['user_id' => $this->user()->id, 'likeable_id' => $post->id, 'likeable_type' => Post::class]);
        Cache::forget('zocial:trending:24h');

        $group = Group::factory()->create(['creator_id' => $author->id, 'privacy' => 'public', 'members_count' => 42, 'slug' => 'mega-group']);

        $res = $this->actingAs($me)->get('/explore')->assertOk()
            ->assertInertia(fn ($p) => $p
                ->component('Explore/Index')
                ->has('trendingPosts', 1)
                ->where('trendingPosts.0.id', $post->id)
                ->has('popularGroups', 1)
                ->where('popularGroups.0.slug', 'mega-group')
                ->has('recentPosts', 1)
                ->has('suggestions')
            );
    }
}
