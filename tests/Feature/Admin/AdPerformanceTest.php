<?php

namespace Tests\Feature\Admin;

use App\Models\AdDailyStat;
use App\Models\Advertisement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * TASK-242: per-ad performance report — impressions, clicks, CTR, status,
 * by-date chart; totals must equal the ad_daily_stats sums.
 */
class AdPerformanceTest extends TestCase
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

    private function pageProps(TestResponse $response): array
    {
        return $response->original->getData()['page']['props'];
    }

    private function makeAd(): Advertisement
    {
        return Advertisement::create([
            'title' => 'Reported ad',
            'format' => 'banner',
            'placement' => 'feed_banner',
            'media_path' => 'ads/creative.webp',
            'mime_type' => 'image/webp',
            'file_size' => 64,
            'destination_url' => 'https://partner.example/landing',
            'starts_at' => now()->subDays(3),
            'ends_at' => now()->addDay(),
            'is_active' => true,
        ]);
    }

    private function stat(Advertisement $ad, string $date, int $impressions, int $clicks): void
    {
        AdDailyStat::create([
            'advertisement_id' => $ad->id,
            'date' => $date,
            'impressions' => $impressions,
            'clicks' => $clicks,
        ]);
    }

    public function test_report_shows_totals_ctr_and_status_per_ad(): void
    {
        $this->provisionAndLoginOwner();
        $ad = $this->makeAd();
        $this->stat($ad, now()->subDays(2)->toDateString(), 120, 6);
        $this->stat($ad, now()->toDateString(), 80, 4);

        $response = $this->admin('GET', "/ads/{$ad->id}/performance");
        $response->assertOk();

        $props = $this->pageProps($response);

        $this->assertSame(200, $props['totals']['impressions']);
        $this->assertSame(10, $props['totals']['clicks']);
        $this->assertSame(5.0, $props['totals']['ctr']);
        $this->assertSame('running', $props['ad']['state']);
        $this->assertSame('Running', $props['ad']['state_label']);
    }

    public function test_totals_equal_the_ad_daily_stats_sums(): void
    {
        $this->provisionAndLoginOwner();
        $ad = $this->makeAd();
        $this->stat($ad, now()->subDays(2)->toDateString(), 7, 1);
        $this->stat($ad, now()->subDays(1)->toDateString(), 11, 0);
        // A second ad must not leak into this report.
        $other = $this->makeAd();
        $this->stat($other, now()->toDateString(), 999, 999);

        $props = $this->pageProps($this->admin('GET', "/ads/{$ad->id}/performance"));

        $sum = DB::table('ad_daily_stats')
            ->where('advertisement_id', $ad->id)
            ->selectRaw('COALESCE(SUM(impressions), 0) AS impressions, COALESCE(SUM(clicks), 0) AS clicks')
            ->first();

        $this->assertSame((int) $sum->impressions, $props['totals']['impressions']);
        $this->assertSame((int) $sum->clicks, $props['totals']['clicks']);
        $seriesSum = array_sum(array_column($props['series'], 'impressions'));
        $this->assertSame($props['totals']['impressions'], $seriesSum, 'chart and totals must agree');
    }

    public function test_chart_is_a_zero_filled_daily_series(): void
    {
        $this->provisionAndLoginOwner();
        $ad = $this->makeAd();
        $this->stat($ad, now()->subDays(2)->toDateString(), 10, 2);
        $this->stat($ad, now()->toDateString(), 5, 1);

        $props = $this->pageProps($this->admin('GET', "/ads/{$ad->id}/performance"));

        $buckets = array_column($props['series'], 'bucket');
        $this->assertSame(
            [now()->subDays(2)->toDateString(), now()->subDay()->toDateString(), now()->toDateString()],
            $buckets,
        );

        $gap = $props['series'][1];
        $this->assertSame(0, $gap['impressions']);
        $this->assertSame(0, $gap['clicks']);
        $this->assertNull($gap['ctr'], 'no impressions means no percentage');

        $this->assertSame(20.0, $props['series'][0]['ctr']);
    }

    public function test_fresh_ad_reports_empty_series_and_null_ctr(): void
    {
        $this->provisionAndLoginOwner();
        $ad = $this->makeAd();

        $props = $this->pageProps($this->admin('GET', "/ads/{$ad->id}/performance"));

        $this->assertSame(0, $props['totals']['impressions']);
        $this->assertSame(0, $props['totals']['clicks']);
        $this->assertNull($props['totals']['ctr']);
        $this->assertSame([], $props['series']);
    }

    public function test_report_requires_an_authenticated_owner(): void
    {
        $ad = $this->makeAd();

        $this->admin('GET', "/ads/{$ad->id}/performance")->assertRedirect('http://'.config('admin.domain').'/login');
    }
}
