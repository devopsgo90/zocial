<?php

namespace Tests\Feature\Admin;

use App\Models\Advertisement;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdvertisementCrudTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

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

    private function admin(string $method, string $path, array $data = []): \Illuminate\Testing\TestResponse
    {
        return $this->call($method, 'http://'.config('admin.domain').$path, $data);
    }

    private function pageProps(\Illuminate\Testing\TestResponse $response): array
    {
        return $response->original->getData()['page']['props'];
    }

    private function adPayload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Launch promo',
            'description' => 'First ad',
            'format' => 'banner',
            'placement' => 'sidebar_banner',
            'destination_url' => 'https://example.com/launch',
            'starts_at' => now()->subHour()->format('Y-m-d\TH:i'),
            'ends_at' => now()->addHour()->format('Y-m-d\TH:i'),
            'is_active' => '1',
        ], $overrides);
    }

    private function createAdViaHttp(array $overrides = [], ?UploadedFile $media = null): Advertisement
    {
        $media ??= UploadedFile::fake()->image('banner.jpg', 640, 360);
        $data = array_merge($this->adPayload($overrides), ['media' => $media]);
        $response = $this->admin('POST', '/ads', $data);

        $ad = Advertisement::where('title', $overrides['title'] ?? 'Launch promo')
            ->latest('id')
            ->firstOrFail();

        $response->assertRedirect('http://'.config('admin.domain')."/ads/{$ad->id}/edit");
        $response->assertSessionHas('success');

        return $ad;
    }

    public function test_owner_can_open_index_create_and_edit(): void
    {
        $this->provisionAndLoginOwner();

        $this->admin('GET', '/ads')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Ads/Index')->has('ads')->has('pagination')->has('counts'));

        $this->admin('GET', '/ads/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Ads/Create'));

        $ad = $this->createAdViaHttp();

        $this->admin('GET', "/ads/{$ad->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Ads/Edit')->has('ad'));
    }

    public function test_create_stores_media_and_audits(): void
    {
        Storage::fake('media');
        $this->provisionAndLoginOwner();

        $ad = $this->createAdViaHttp(
            ['title' => 'Banner promo'],
            UploadedFile::fake()->image('banner.jpg', 800, 400),
        );

        $this->assertSame('banner', $ad->format->value);
        $this->assertSame('sidebar_banner', $ad->placement->value);
        $this->assertStringStartsWith('ads/', $ad->media_path);
        $this->assertSame('image/webp', $ad->mime_type);
        $this->assertSame(800, $ad->width);
        $this->assertSame(400, $ad->height);
        $this->assertSame(Storage::disk('media')->size($ad->media_path), $ad->file_size);
        $this->assertTrue(Storage::disk('media')->exists($ad->media_path));
        $this->assertTrue($ad->is_active);
        $this->assertSame('running', $ad->state->value);
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'ads.created',
            'target_type' => Advertisement::class,
            'target_id' => $ad->id,
        ]);
    }

    public function test_create_validates_media_destination_and_dates(): void
    {
        $this->provisionAndLoginOwner();

        // Media is required on create.
        $this->admin('POST', '/ads', $this->adPayload())
            ->assertSessionHasErrors('media');
        $this->assertDatabaseCount('advertisements', 0);

        // Only http/https destinations.
        $this->admin('POST', '/ads', $this->adPayload([
            'destination_url' => 'ftp://example.com',
        ], UploadedFile::fake()->image('banner.jpg', 640, 360)))
            ->assertSessionHasErrors('destination_url');
        $this->assertDatabaseCount('advertisements', 0);

        // Ends at must not precede starts at.
        $this->admin('POST', '/ads', $this->adPayload([
            'ends_at' => now()->subDay()->format('Y-m-d\TH:i'),
        ], UploadedFile::fake()->image('banner.jpg', 640, 360)))
            ->assertSessionHasErrors('ends_at');
        $this->assertDatabaseCount('advertisements', 0);

        // SVG is not an allowed upload.
        $this->admin('POST', '/ads', $this->adPayload(), UploadedFile::fake()->create('ad.svg', 10, 'image/svg+xml'))
            ->assertSessionHasErrors('media');
        $this->assertDatabaseCount('advertisements', 0);
    }

    public function test_update_replaces_media_and_audits(): void
    {
        Storage::fake('media');
        $this->provisionAndLoginOwner();

        $ad = $this->createAdViaHttp();
        $oldPath = $ad->media_path;

        $response = $this->admin('POST', "/ads/{$ad->id}", array_merge(
            $this->adPayload([
                'title' => 'Updated promo',
                'ends_at' => now()->addHours(3)->format('Y-m-d\TH:i'),
            ]),
            [
                'media' => UploadedFile::fake()->image('banner2.png', 640, 320),
                'is_active' => '1',
            ],
        ));

        $response->assertSessionHas('success');

        $ad->refresh();

        $this->assertSame('Updated promo', $ad->title);
        $this->assertNotSame($oldPath, $ad->media_path);
        $this->assertSame('image/webp', $ad->mime_type);
        $this->assertFalse(Storage::disk('media')->exists($oldPath));
        $this->assertTrue(Storage::disk('media')->exists($ad->media_path));
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'ads.updated',
            'target_type' => Advertisement::class,
            'target_id' => $ad->id,
        ]);
    }

    public function test_status_toggle_is_audited(): void
    {
        Storage::fake('media');
        $this->provisionAndLoginOwner();

        $ad = $this->createAdViaHttp(['is_active' => '0']);
        $this->assertFalse($ad->is_active);

        $this->admin('POST', "/ads/{$ad->id}/status", ['is_active' => '1'])
            ->assertSessionHas('success');
        $this->assertTrue($ad->fresh()->is_active);

        $this->admin('POST', "/ads/{$ad->id}/status", ['is_active' => '0'])
            ->assertSessionHas('success');
        $this->assertFalse($ad->fresh()->is_active);

        $this->assertSame(1, DB::table('admin_audit_logs')->where('action', 'ads.created')->where('target_id', $ad->id)->count());
        $this->assertSame(2, DB::table('admin_audit_logs')->where('action', 'ads.status')->where('target_id', $ad->id)->count());
    }

    public function test_delete_soft_deletes_media_and_audits(): void
    {
        Storage::fake('media');
        $this->provisionAndLoginOwner();

        $ad = $this->createAdViaHttp();
        $path = $ad->media_path;

        $this->admin('POST', "/ads/{$ad->id}/delete")
            ->assertRedirect('http://'.config('admin.domain').'/ads');
        $this->assertSoftDeleted('advertisements', ['id' => $ad->id]);
        $this->assertFalse(Storage::disk('media')->exists($path));
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'ads.deleted',
            'target_type' => Advertisement::class,
            'target_id' => $ad->id,
        ]);

        $props = $this->pageProps($this->admin('GET', '/ads'));
        $this->assertNotContains($ad->id, collect($props['ads'])->pluck('id')->all());
    }

    public function test_index_filters_by_derived_state(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-26 12:00:00'));
        $this->provisionAndLoginOwner();

        $make = function (array $overrides) {
            return Advertisement::create(array_merge([
                'title' => 'Ad',
                'description' => null,
                'format' => 'banner',
                'placement' => 'sidebar_banner',
                'media_path' => 'ads/placeholder.webp',
                'mime_type' => 'image/webp',
                'file_size' => 1,
                'destination_url' => 'https://example.com',
                'starts_at' => '2026-12-26 12:00:00',
                'ends_at' => '2026-12-26 13:00:00',
                'is_active' => true,
            ], $overrides));
        };

        $make(['title' => 'Running ad', 'starts_at' => '2026-12-26 11:00:00', 'ends_at' => '2026-12-26 13:00:00']);
        $make(['title' => 'Scheduled ad', 'starts_at' => '2026-12-26 13:00:00', 'ends_at' => '2026-12-26 14:00:00']);
        $make(['title' => 'Expired ad', 'starts_at' => '2026-12-26 08:00:00', 'ends_at' => '2026-12-26 09:00:00']);
        $make(['title' => 'Paused ad', 'is_active' => false, 'starts_at' => '2026-12-26 11:00:00', 'ends_at' => '2026-12-26 13:00:00']);

        $running = $this->pageProps($this->admin('GET', '/ads?state=running'));
        $this->assertSame(['Running ad'], collect($running['ads'])->pluck('title')->all());
        $this->assertSame(1, $running['counts']['running']);
        $this->assertSame(4, $running['counts']['all']);

        $scheduled = $this->pageProps($this->admin('GET', '/ads?state=scheduled'));
        $this->assertSame(['Scheduled ad'], collect($scheduled['ads'])->pluck('title')->all());

        $expired = $this->pageProps($this->admin('GET', '/ads?state=expired'));
        $this->assertSame(['Expired ad'], collect($expired['ads'])->pluck('title')->all());

        $paused = $this->pageProps($this->admin('GET', '/ads?state=paused'));
        $this->assertSame(['Paused ad'], collect($paused['ads'])->pluck('title')->all());
    }

    public function test_guest_and_social_user_cannot_access_ads(): void
    {
        $admin = 'http://'.config('admin.domain');

        $this->get($admin.'/ads')->assertRedirect($admin.'/login');

        $user = \App\Models\User::factory()->create();
        $this->actingAs($user)->get($admin.'/ads')->assertRedirect($admin.'/login');
    }

    public function test_media_route_is_owner_only(): void
    {
        Storage::fake('media');
        $this->provisionAndLoginOwner();

        $ad = $this->createAdViaHttp();

        $this->admin('GET', "/ads/{$ad->id}/media")
            ->assertOk()
            ->assertOk();
        $this->assertStringContainsString('image/webp', $this->admin('GET', "/ads/{$ad->id}/media")->headers->get('content-type'));

        $user = \App\Models\User::factory()->create();
        $this->actingAs($user)->get('http://'.config('admin.domain')."/ads/{$ad->id}/media")
            ->assertRedirect('http://'.config('admin.domain').'/login');
    }

    public function test_inactive_and_scheduled_ad_media_is_previewable_by_owner_only(): void
    {
        Storage::fake('media');
        $this->provisionAndLoginOwner();

        // TASK-239: state must never gate the owner's own preview.
        $paused = $this->createAdViaHttp(['title' => 'Paused creative', 'is_active' => '0']);
        $this->assertFalse($paused->fresh()->is_active);
        $this->admin('GET', "/ads/{$paused->id}/media")->assertOk();

        $scheduled = $this->createAdViaHttp([
            'title' => 'Future creative',
            'starts_at' => now()->addWeek()->format('Y-m-d\TH:i'),
            'ends_at' => now()->addWeeks(2)->format('Y-m-d\TH:i'),
        ]);
        $this->admin('GET', "/ads/{$scheduled->id}/media")->assertOk();

        // A different authenticated principal is still not the owner.
        $user = \App\Models\User::factory()->create();
        $this->actingAs($user)->get('http://'.config('admin.domain')."/ads/{$paused->id}/media")
            ->assertRedirect('http://'.config('admin.domain').'/login');
    }
}