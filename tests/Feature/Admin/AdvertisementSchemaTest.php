<?php

namespace Tests\Feature\Admin;

use App\Enums\AdState;
use App\Models\AdDailyStat;
use App\Models\Advertisement;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdvertisementSchemaTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function ad(array $attributes = []): Advertisement
    {
        return Advertisement::create(array_merge([
            'title' => 'Test ad',
            'description' => null,
            'format' => 'banner',
            'placement' => 'sidebar_banner',
            'media_path' => 'ads/test.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => 1024,
            'width' => 1200,
            'height' => 600,
            'destination_url' => 'https://example.com',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHour(),
            'is_active' => true,
        ], $attributes));
    }

    public function test_tables_columns_and_indexes_exist(): void
    {
        $this->assertTrue(Schema::hasTable('advertisements'));
        $this->assertTrue(Schema::hasTable('ad_daily_stats'));

        foreach ([
            'title', 'description', 'format', 'placement', 'media_path', 'mime_type',
            'file_size', 'width', 'height', 'duration_seconds', 'destination_url',
            'starts_at', 'ends_at', 'is_active', 'deleted_at',
        ] as $column) {
            $this->assertTrue(Schema::hasColumn('advertisements', $column), "advertisements.{$column}");
        }

        $advertisements = collect(Schema::getIndexes('advertisements'));

        $this->assertTrue(
            $advertisements->contains(fn (array $index) => ($index['name'] ?? null) === 'advertisements_placement_active_starts_ends_index'),
            'composite delivery index is missing',
        );

        $stats = collect(Schema::getIndexes('ad_daily_stats'));

        $this->assertTrue(
            $stats->contains(fn (array $index) => ($index['name'] ?? null) === 'ad_daily_stats_advertisement_id_date_unique'
                && ($index['columns'] ?? []) === ['advertisement_id', 'date']),
            'unique (advertisement_id, date) index is missing',
        );
        $this->assertTrue(
            $stats->contains(fn (array $index) => ($index['name'] ?? null) === 'ad_daily_stats_date_index'),
            'date index is missing',
        );
        $this->assertTrue(Schema::hasColumn('ad_daily_stats', 'impressions'));
        $this->assertTrue(Schema::hasColumn('ad_daily_stats', 'clicks'));
    }

    public function test_state_is_derived_from_schedule_and_pause_flag(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-26 12:00:00'));

        $scheduled = $this->ad(['starts_at' => '2026-12-26 13:00:00', 'ends_at' => '2026-12-26 14:00:00']);
        $running = $this->ad();
        $expired = $this->ad(['starts_at' => '2026-12-26 08:00:00', 'ends_at' => '2026-12-26 09:00:00']);
        $paused = $this->ad(['is_active' => false]);

        $this->assertSame(AdState::Scheduled, $scheduled->state);
        $this->assertSame(AdState::Running, $running->state);
        $this->assertSame(AdState::Expired, $expired->state);
        $this->assertSame(AdState::Paused, $paused->state);

        $this->assertSame('Scheduled', $scheduled->state->label());
        $this->assertTrue($running->state->isLive());
        $this->assertFalse($expired->state->isLive());
        $this->assertFalse($paused->state->isLive());

        $this->assertTrue($scheduled->isScheduled());
        $this->assertTrue($running->isRunning());
        $this->assertTrue($expired->isExpired());
        $this->assertTrue($paused->isPaused());
    }

    public function test_daily_stats_are_unique_per_ad_and_date(): void
    {
        $ad = $this->ad();

        AdDailyStat::create([
            'advertisement_id' => $ad->id,
            'date' => '2026-12-26',
            'impressions' => 10,
            'clicks' => 2,
        ]);

        $this->expectException(UniqueConstraintViolationException::class);

        AdDailyStat::create([
            'advertisement_id' => $ad->id,
            'date' => '2026-12-26',
            'impressions' => 1,
            'clicks' => 0,
        ]);
    }

    public function test_deleting_an_ad_removes_its_daily_stats(): void
    {
        $ad = $this->ad();

        AdDailyStat::create([
            'advertisement_id' => $ad->id,
            'date' => '2026-12-26',
            'impressions' => 5,
            'clicks' => 1,
        ]);

        $ad->forceDelete();

        $this->assertDatabaseCount('ad_daily_stats', 0);
    }
}