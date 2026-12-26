<?php

namespace Tests\Feature\Ads;

use App\Models\Advertisement;
use App\Models\User;
use App\Services\AdDeliveryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * TASK-246: end-to-end scheduling boundary on the serving surface — a
 * scheduled ad appears at its start and disappears at its end without any
 * manual cache flush (the 30 s TTL must expire out), and its media follows
 * the same gate on the user site.
 */
class AdLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
        Storage::disk('media')->put('ads/creative.webp', 'RIFF....WEBPVP8 ');
    }

    private function serve(string $placement): TestResponse
    {
        return $this->actingAs(User::factory()->create(['email_verified_at' => now()]))
            ->get('/ads/serve?placement='.$placement);
    }

    public function test_scheduled_ad_appears_at_start_and_disappears_at_end(): void
    {
        $ad = Advertisement::create([
            'title' => 'Window ad',
            'format' => 'banner',
            'placement' => 'feed_banner',
            'media_path' => 'ads/creative.webp',
            'mime_type' => 'image/webp',
            'file_size' => 16,
            'destination_url' => 'https://partner.example/launch',
            'starts_at' => now()->addHours(2),
            'ends_at' => now()->addHours(6),
            'is_active' => true,
        ]);

        // 1. Before the window: not served, media gated, no stale cache entry
        // for the served list either.
        $this->assertSame([], $this->serve('feed_banner')->json('ads'));
        $this->actingAs(User::factory()->create(['email_verified_at' => now()]))
            ->get("/ads/{$ad->id}/media")->assertNotFound();

        // 2. At the exact start (inclusive boundary): appears without any
        // manual flush — the pre-start empty-list cache has expired by now.
        $this->travelTo($ad->starts_at);
        $this->assertSame([$ad->id], array_column($this->serve('feed_banner')->json('ads'), 'id'));
        $this->actingAs(User::factory()->create(['email_verified_at' => now()]))
            ->get("/ads/{$ad->id}/media")->assertOk();

        // 3. One second before the end it is still live.
        $this->travelTo($ad->ends_at->subSecond());
        $this->assertNotEmpty($this->serve('feed_banner')->json('ads'));

        // 4. At the end (exclusive boundary): the query-time gates flip
        // immediately — media 404s, the impression beacon 404s.
        $this->travelTo($ad->ends_at);
        $this->actingAs(User::factory()->create(['email_verified_at' => now()]))
            ->get("/ads/{$ad->id}/media")->assertNotFound();
        $this->actingAs(User::factory()->create(['email_verified_at' => now()]))
            ->get("/ads/{$ad->id}/impression")->assertNotFound();

        // 5. The served list drops it once the documented 30 s delivery TTL
        // expires — no manual flush anywhere in this test.
        $this->travel(31)->seconds();
        $this->assertSame([], $this->serve('feed_banner')->json('ads'));
    }

    public function test_deactivating_an_running_ad_removes_it_after_the_cache_window(): void
    {
        $ad = Advertisement::create([
            'title' => 'Live ad',
            'format' => 'banner',
            'placement' => 'sidebar_banner',
            'media_path' => 'ads/creative.webp',
            'mime_type' => 'image/webp',
            'file_size' => 16,
            'destination_url' => 'https://partner.example/x',
            'starts_at' => now()->subHour(),
            'ends_at' => null,
            'is_active' => true,
        ]);

        $this->assertNotEmpty($this->serve('sidebar_banner')->json('ads'));

        $ad->forceFill(['is_active' => false])->save();
        // Without the admin flush (raw fill/save bypasses the controller), the
        // 30 s delivery TTL must self-heal.
        $this->travel(31)->seconds();
        $this->assertSame([], $this->serve('sidebar_banner')->json('ads'));

        app(AdDeliveryService::class)->flush();
        $this->assertSame([], $this->serve('sidebar_banner')->json('ads'));
    }
}
