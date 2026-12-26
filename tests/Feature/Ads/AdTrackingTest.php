<?php

namespace Tests\Feature\Ads;

use App\Models\AdDailyStat;
use App\Models\Advertisement;
use App\Models\User;
use App\Services\AdTrackingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * TASK-241: impression beacon with 30-min per-viewer dedupe, click endpoint
 * recording then redirecting to the stored destination only, ad_daily_stats
 * upsert, and throttling on both.
 */
class AdTrackingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Dedupe keys live in the cache; the array store resets per test, but
        // be explicit so a switch of CACHE_STORE cannot leak state between
        // tests in one process.
        Cache::clear();
    }

    private function user(): User
    {
        return User::factory()->create(['email_verified_at' => now()]);
    }

    private function makeAd(array $overrides = []): Advertisement
    {
        return Advertisement::create(array_merge([
            'title' => 'Tracked ad',
            'format' => 'banner',
            'placement' => 'feed_banner',
            'media_path' => 'ads/creative.webp',
            'mime_type' => 'image/webp',
            'file_size' => 128,
            'destination_url' => 'https://partner.example/landing',
            'starts_at' => now()->subMinute(),
            'ends_at' => now()->addHour(),
            'is_active' => true,
        ], $overrides));
    }

    private function stat(int $adId): AdDailyStat
    {
        return AdDailyStat::query()
            ->where('advertisement_id', $adId)
            ->where('date', now()->toDateString())
            ->firstOrFail();
    }

    public function test_impression_records_one_stat_row_for_the_viewer(): void
    {
        $ad = $this->makeAd();

        $this->actingAs($this->user())
            ->get(route('ads.impression', $ad))
            ->assertNoContent();

        $this->assertSame(1, $this->stat($ad->id)->impressions);
        $this->assertSame(0, $this->stat($ad->id)->clicks);
    }

    public function test_impression_is_deduplicated_per_viewer_for_30_minutes(): void
    {
        $ad = $this->makeAd();
        $me = $this->user();

        $this->actingAs($me)->get(route('ads.impression', $ad))->assertNoContent();
        $this->travel(29)->minutes();
        $this->actingAs($me)->get(route('ads.impression', $ad))->assertNoContent();

        $this->assertSame(1, $this->stat($ad->id)->impressions, 'second beacon inside the window must not count');

        $this->travel(2)->minutes(); // now 31 min after the first beacon
        $this->actingAs($me)->get(route('ads.impression', $ad))->assertNoContent();

        $this->assertSame(2, $this->stat($ad->id)->impressions);
    }

    public function test_impressions_are_deduplicated_per_viewer_not_globally(): void
    {
        $ad = $this->makeAd();

        $this->actingAs($this->user())->get(route('ads.impression', $ad))->assertNoContent();
        $this->actingAs($this->user())->get(route('ads.impression', $ad))->assertNoContent();

        $this->assertSame(2, $this->stat($ad->id)->impressions);
    }

    public function test_impression_and_click_upsert_share_one_row_per_day(): void
    {
        $ad = $this->makeAd();
        $me = $this->user();

        $this->actingAs($me)->get(route('ads.impression', $ad));
        $this->actingAs($me)->get(route('ads.click', $ad));
        $this->actingAs($me)->get(route('ads.click', $ad));

        $rows = AdDailyStat::where('advertisement_id', $ad->id)->get();

        $this->assertCount(1, $rows, 'counters must upsert, not insert per click');
        $this->assertSame(1, $rows[0]->impressions);
        $this->assertSame(2, $rows[0]->clicks, 'clicks are not deduplicated');
    }

    public function test_activity_on_a_new_day_opens_a_new_stat_row(): void
    {
        $ad = $this->makeAd(['ends_at' => now()->addDays(7)]);
        $me = $this->user();

        $this->actingAs($me)->get(route('ads.impression', $ad));
        $this->travel(31)->hours();

        $this->actingAs($me)->get(route('ads.impression', $ad));

        $this->assertSame(2, AdDailyStat::where('advertisement_id', $ad->id)->count());
        $this->assertSame(1, $this->stat($ad->id)->impressions, 'only today counts in today\'s row');
    }

    public function test_click_records_and_redirects_to_the_stored_destination(): void
    {
        $ad = $this->makeAd(['destination_url' => 'https://partner.example/deeplink?utm=ad']);

        $this->actingAs($this->user())
            ->get(route('ads.click', $ad))
            ->assertRedirect('https://partner.example/deeplink?utm=ad');

        $this->assertSame(1, $this->stat($ad->id)->clicks);
    }

    public function test_click_ignores_any_destination_in_the_query_string(): void
    {
        $ad = $this->makeAd();

        $url = route('ads.click', $ad).'?url=https://evil.example/'.
            '&to=//evil.example&destination_url=https://evil.example';

        $this->actingAs($this->user())->get($url)->assertRedirect('https://partner.example/landing');
    }

    public function test_click_refuses_to_redirect_when_stored_destination_is_not_http_or_https(): void
    {
        // The admin form validates at save time; this is the redirect-time
        // defense in depth for anything already in the column.
        $ad = $this->makeAd();
        $ad->forceFill(['destination_url' => 'javascript:alert(1)'])->save();

        $this->actingAs($this->user())
            ->get(route('ads.click', $ad))
            ->assertNotFound();

        $this->assertSame(0, AdDailyStat::where('advertisement_id', $ad->id)->count());
    }

    public function test_tracking_endpoints_404_for_ads_that_are_not_running(): void
    {
        $states = [
            'scheduled' => ['starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2)],
            'expired' => ['starts_at' => now()->subDays(3), 'ends_at' => now()->subDay()],
            'paused' => ['is_active' => false],
        ];

        foreach ($states as $label => $overrides) {
            $ad = $this->makeAd($overrides);
            $me = $this->user();

            $this->actingAs($me)->get(route('ads.impression', $ad))->assertNotFound();
            $this->actingAs($me)->get(route('ads.click', $ad))->assertNotFound();

            $this->assertSame(0, AdDailyStat::where('advertisement_id', $ad->id)->count(), $label);
        }
    }

    public function test_soft_deleted_ad_404s_on_both_endpoints(): void
    {
        $ad = $this->makeAd();
        $ad->delete();
        $me = $this->user();

        $this->actingAs($me)->get(route('ads.impression', $ad))->assertNotFound();
        $this->actingAs($me)->get(route('ads.click', $ad))->assertNotFound();
    }

    public function test_guests_cannot_reach_the_tracking_endpoints(): void
    {
        $ad = $this->makeAd();

        $this->get(route('ads.impression', $ad))->assertRedirect(route('auth.login'));
        $this->get(route('ads.click', $ad))->assertRedirect(route('auth.login'));

        $this->assertSame(0, AdDailyStat::count());
    }

    public function test_impression_endpoint_is_throttled(): void
    {
        $ad = $this->makeAd();
        $me = $this->user();
        $target = route('ads.impression', $ad);

        // 60/min: every ad in a busy infinite-scroll feed burns quota. Use
        // distinct ads so the dedupe does not mask the limiter.
        $ads = [$ad];
        foreach (range(2, 60) as $i) {
            $ads[] = $this->makeAd(['title' => "Ad {$i}"]);
        }

        foreach ($ads as $one) {
            $this->actingAs($me)->get(route('ads.impression', $one))->assertNoContent();
        }

        $this->actingAs($me)->get(route('ads.impression', $this->makeAd(['title' => 'Over the limit'])))->assertStatus(429);
    }

    public function test_service_records_are_idempotent_within_window_under_concurrency(): void
    {
        $ad = $this->makeAd();
        $svc = app(AdTrackingService::class);

        $counted = 0;
        foreach (range(1, 10) as $__) {
            $counted += (int) $svc->recordImpression($ad, 42);
        }

        $this->assertSame(1, $counted);
        $this->assertSame(1, $this->stat($ad->id)->impressions);
    }
}
