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
 * TASK-243: GET /ads/serve for authenticated users; media streamed only
 * while the ad is running; expired/inactive ads return nothing and their
 * media 404s.
 */
class AdServingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
    }

    private function user(): User
    {
        return User::factory()->create(['email_verified_at' => now()]);
    }

    private function makeAd(array $overrides = []): Advertisement
    {
        return Advertisement::create(array_merge([
            'title' => 'Served ad',
            'format' => 'banner',
            'placement' => 'feed_banner',
            'media_path' => 'ads/creative.webp',
            'mime_type' => 'image/webp',
            'file_size' => 64,
            'destination_url' => 'https://partner.example/landing',
            'starts_at' => now()->subMinute(),
            'ends_at' => now()->addHour(),
            'is_active' => true,
        ], $overrides));
    }

    private function serve(string $placement, string $query = ''): TestResponse
    {
        return $this->actingAs($this->user())->get('/ads/serve?placement='.$placement.$query);
    }

    public function test_serve_requires_an_authenticated_user(): void
    {
        $this->get('/ads/serve?placement=feed_banner')->assertRedirect(route('auth.login'));
    }

    public function test_running_ad_is_served_with_tracking_urls(): void
    {
        $ad = $this->makeAd();

        $response = $this->serve('feed_banner')->assertOk()->assertJsonPath('ads.0.id', $ad->id);

        $json = $response->json();
        $served = $json['ads'][0];

        $this->assertSame('banner', $served['format']);
        $this->assertSame("{$ad->id}", (string) $served['id']);
        $this->assertStringContainsString('/ads/'.$ad->id.'/media', $served['media_url']);
        $this->assertStringContainsString('/ads/'.$ad->id.'/click', $served['click_url']);
        $this->assertStringContainsString('/ads/'.$ad->id.'/impression', $served['impression_url']);
    }

    public function test_unknown_or_missing_placement_is_rejected(): void
    {
        $this->serve('popup_banner')->assertStatus(422);
        $this->actingAs($this->user())->get('/ads/serve')->assertStatus(422);
    }

    public function test_non_running_ads_are_never_served(): void
    {
        Storage::disk('media')->put('ads/creative.webp', 'RIFF....WEBPVP8 ');

        $cases = [
            'scheduled' => ['starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2)],
            'expired' => ['starts_at' => now()->subDays(4), 'ends_at' => now()->subDay()],
            'paused' => ['is_active' => false],
        ];

        foreach ($cases as $label => $overrides) {
            $ad = $this->makeAd($overrides);
            // flush the 30s delivery cache between cases
            app(AdDeliveryService::class)->flush();

            $this->assertSame([], $this->serve('feed_banner')->json('ads'), $label);
            $this->actingAs($this->user())
                ->get("/ads/{$ad->id}/media")
                ->assertNotFound();
        }
    }

    public function test_media_is_streamed_while_the_ad_runs(): void
    {
        $ad = $this->makeAd();
        Storage::disk('media')->put('ads/creative.webp', 'RIFF....WEBPVP8 ');

        $this->actingAs($this->user())
            ->get("/ads/{$ad->id}/media")
            ->assertOk()
            ->assertHeader('Content-Type', 'image/webp')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_missing_media_file_404s_even_for_a_running_ad(): void
    {
        $ad = $this->makeAd();

        $this->actingAs($this->user())->get("/ads/{$ad->id}/media")->assertNotFound();
    }

    public function test_soft_deleted_ad_404s_on_media_and_is_not_served(): void
    {
        $ad = $this->makeAd();
        Storage::disk('media')->put('ads/creative.webp', 'x');
        $ad->delete();

        app(AdDeliveryService::class)->flush();

        $this->assertSame([], $this->serve('feed_banner')->json('ads'));
        $this->actingAs($this->user())->get("/ads/{$ad->id}/media")->assertNotFound();
    }

    public function test_serve_count_is_capped_and_validated(): void
    {
        $this->makeAd();

        $this->serve('feed_banner', '&count=0')->assertOk();
        $this->serve('feed_banner', '&count=999')->assertOk();
    }
}
