<?php

namespace Tests\Feature\Admin;

use App\Models\Advertisement;
use App\Services\AdDeliveryService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * TASK-240: eligibility at query time, per placement, rotation, 30s cache
 * invalidated on ad change.
 */
class AdDeliveryServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function makeAd(array $overrides = []): Advertisement
    {
        return Advertisement::create(array_merge([
            'title' => 'Serving ad',
            'format' => 'banner',
            'placement' => 'sidebar_banner',
            'media_path' => 'ads/creative.webp',
            'mime_type' => 'image/webp',
            'file_size' => 128,
            'width' => 640,
            'height' => 360,
            'destination_url' => 'https://example.com/x',
            'starts_at' => now()->subMinute(),
            'ends_at' => now()->addHour(),
            'is_active' => true,
        ], $overrides));
    }

    private function service(): AdDeliveryService
    {
        return app(AdDeliveryService::class);
    }

    public function test_eligibility_travels_across_start_and_end_boundaries(): void
    {
        Carbon::setTestNow(now()->startOfSecond());
        $ad = $this->makeAd([
            'starts_at' => now()->addHour(),
            'ends_at' => now()->addDays(2),
        ]);
        $svc = $this->service();

        $this->assertSame([], $svc->forPlacement('sidebar_banner'), 'not started yet');

        Carbon::setTestNow(now()->addHour());
        $svc->flush();
        $served = $svc->forPlacement('sidebar_banner');
        $this->assertCount(1, $served);
        $this->assertSame($ad->id, $served[0]['id']);

        Carbon::setTestNow(now()->addDays(2));
        $svc->flush();
        $this->assertSame([], $svc->forPlacement('sidebar_banner'), 'end boundary is exclusive');
    }

    public function test_only_eligible_states_and_placements_are_served(): void
    {
        $sidebar = $this->makeAd();
        $feed = $this->makeAd(['title' => 'Feed one', 'placement' => 'feed_banner']);
        $this->makeAd(['title' => 'Paused', 'is_active' => false]);
        $this->makeAd(['title' => 'Future', 'starts_at' => now()->addDay()]);
        $this->makeAd(['title' => 'Over', 'starts_at' => now()->subDays(3), 'ends_at' => now()->subDay()]);
        $gone = $this->makeAd(['title' => 'Deleted']);
        $gone->delete();

        $svc = $this->service();

        $this->assertSame([$sidebar->id], array_column($svc->forPlacement('sidebar_banner', 10), 'id'));
        $this->assertSame([$feed->id], array_column($svc->forPlacement('feed_banner', 10), 'id'));
        $this->assertSame([], $svc->forPlacement('explore_banner', 10));
    }

    public function test_payload_never_leaks_storage_paths(): void
    {
        $this->makeAd();

        $served = $this->service()->forPlacement('sidebar_banner');

        $this->assertArrayNotHasKey('media_path', $served[0]);
        $this->assertArrayNotHasKey('mime_type', $served[0]);
        $this->assertSame('https://example.com/x', $served[0]['destination_url']);
    }

    public function test_rotation_cycles_between_eligible_creatives(): void
    {
        $a = $this->makeAd(['title' => 'A']);
        $b = $this->makeAd(['title' => 'B', 'starts_at' => now()]);

        $svc = $this->service();
        $first = $svc->forPlacement('sidebar_banner')[0]['id'];
        $second = $svc->forPlacement('sidebar_banner')[0]['id'];
        $third = $svc->forPlacement('sidebar_banner')[0]['id'];

        $this->assertContains($first, [$a->id, $b->id]);
        $this->assertNotSame($first, $second, 'consecutive calls rotate');
        $this->assertSame($first, $third, 'two-item pool alternates');

        $two = $svc->forPlacement('sidebar_banner', 2);
        $this->assertCount(2, $two);
        $this->assertEqualsCanonicalizing([$a->id, $b->id], array_column($two, 'id'));
    }

    public function test_list_is_cached_and_flush_reveals_changes(): void
    {
        $a = $this->makeAd();
        $svc = $this->service();

        $this->assertSame([$a->id], array_column($svc->forPlacement('sidebar_banner', 10), 'id'));

        $b = $this->makeAd(['title' => 'Late arrival']);

        // Still the cached snapshot for this 30s window.
        $this->assertSame([$a->id], array_column($svc->forPlacement('sidebar_banner', 10), 'id'));

        $svc->flush();

        $ids = array_column($svc->forPlacement('sidebar_banner', 10), 'id');
        sort($ids);
        $this->assertSame([$a->id, $b->id], $ids);
    }

    public function test_cache_ttl_is_30_seconds(): void
    {
        Cache::spy();

        $this->service()->forPlacement('sidebar_banner');

        Cache::shouldHaveReceived('remember')
            ->withArgs(fn (string $key, int $ttl): bool => $key === 'zocial:ads:eligible:sidebar_banner' && $ttl === 30)
            ->once();
    }

    public function test_admin_mutation_invalidates_the_delivery_cache(): void
    {
        Storage::fake('media');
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

        $a = $this->makeAd();
        $svc = $this->service();
        $this->assertSame([$a->id], array_column($svc->forPlacement('sidebar_banner', 10), 'id'));

        // Creating through the admin CRUD path must flush delivery immediately.
        $this->call('POST', 'http://'.config('admin.domain').'/ads', array_merge([
            'title' => 'Via http',
            'format' => 'banner',
            'placement' => 'sidebar_banner',
            'destination_url' => 'https://example.com/http',
            'starts_at' => now()->subMinute()->format('Y-m-d\TH:i'),
            'ends_at' => now()->addHour()->format('Y-m-d\TH:i'),
            'is_active' => '1',
            'media' => UploadedFile::fake()->image('banner.jpg', 640, 360),
        ]));

        $ids = array_column($svc->forPlacement('sidebar_banner', 10), 'id');
        $this->assertCount(2, $ids);
        $this->assertContains($a->id, $ids);
    }
}
