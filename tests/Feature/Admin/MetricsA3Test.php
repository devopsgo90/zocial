<?php

namespace Tests\Feature\Admin;

use App\Models\Comment;
use App\Models\Like;
use App\Models\Post;
use App\Models\Share;
use App\Models\User;
use App\Services\Metrics\MetricsService;
use App\Services\Metrics\PresenceTracker;
use App\Services\Metrics\TimeSeriesService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * TASK-219: A3 coverage — presence, sampler/backfill/rollup, summary
 * counts, time-series gaps/peaks and the owner-only JSON endpoints.
 */
class MetricsA3Test extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void
    {
        parent::setUp();

        Redis::del(config('admin.presence_key'));
        Cache::flush();
    }

    protected function tearDown(): void
    {
        Redis::del(config('admin.presence_key'));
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

    private function adminCall(string $method, string $path, array $data = []): \Illuminate\Testing\TestResponse
    {
        return $this->call($method, 'http://'.config('admin.domain').$path, $data);
    }

    private function stamp(object $model, Carbon $when): void
    {
        DB::table($model->getTable())
            ->where('id', $model->getKey())
            ->update(['created_at' => $when, 'updated_at' => $when]);
    }

    // TASK-210 — presence ------------------------------------------------

    public function test_presence_counts_each_user_once_and_expires_after_the_timeout(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-25 12:00:00'));

        $user = User::factory()->create();
        $presence = app(PresenceTracker::class);

        $presence->touch($user->id);
        $presence->touch($user->id); // second tab

        $this->assertSame(1, (int) Redis::zcard(config('admin.presence_key')));
        $this->assertSame(1, $presence->online());

        Carbon::setTestNow(Carbon::parse('2026-12-25 12:03:00'));

        $this->assertSame(0, $presence->online());
    }

    public function test_authenticated_request_writes_a_presence_member(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-25 12:00:00'));

        $user = User::factory()->create();

        $this->actingAs($user)->get('/feed')->assertOk();

        $this->assertSame(1, (int) Redis::zcount(config('admin.presence_key'), 0, now()->timestamp));
        $this->assertGreaterThan(0, (float) Redis::zscore(config('admin.presence_key'), (string) $user->id));
    }

    // TASK-212 — sampler, backfill, rollup --------------------------------

    public function test_sample_writes_one_row_and_upserts_on_rerun(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-25 10:16:01'));

        $user = User::factory()->create();
        $this->stamp($user, now()->subSeconds(30));
        $post = Post::factory()->create(['user_id' => $user->id]);
        $this->stamp($post, now()->subSeconds(20));

        $comment = Comment::factory()->create([
            'post_id' => $post->id,
            'user_id' => $user->id,
        ]);
        $this->stamp($comment, now()->subSeconds(10));

        $like = Like::create([
            'user_id' => $user->id,
            'likeable_id' => $post->id,
            'likeable_type' => $post->getMorphClass(),
        ]);
        $this->stamp($like, now()->subSeconds(5));

        $share = Share::create(['user_id' => $user->id, 'post_id' => $post->id]);
        $this->stamp($share, now()->subSeconds(2));

        app(PresenceTracker::class)->touch($user->id);

        $this->artisan('zocial:metrics:sample')->assertExitCode(0);
        $this->artisan('zocial:metrics:sample')->assertExitCode(0); // idempotent rerun

        $bucket = now()->subMinute()->startOfMinute();
        $row = DB::table('metric_snapshots')
            ->where('resolution', '1m')
            ->where('bucket_at', $bucket)
            ->first();

        $this->assertNotNull($row);
        $this->assertSame(1, (int) $row->registrations);
        $this->assertSame(1, (int) $row->posts);
        $this->assertSame(1, (int) $row->comments);
        $this->assertSame(1, (int) $row->likes);
        $this->assertSame(1, (int) $row->shares);
        $this->assertSame(1, (int) $row->online_users);
        $this->assertSame(1, DB::table('metric_snapshots')->where('resolution', '1m')->where('bucket_at', $bucket)->count());
    }

    public function test_sampler_counts_activity_late_in_the_minute_it_reports(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-25 10:15:01'));

        $user = User::factory()->create();
        $this->stamp($user, Carbon::parse('2026-12-25 10:14:30'));

        // The scheduler runs at the start of the minute; it must not sample
        // the minute that is still in progress (activity later in it would
        // otherwise never be counted).
        $this->artisan('zocial:metrics:sample')->assertExitCode(0);

        Carbon::setTestNow(Carbon::parse('2026-12-25 10:15:30'));
        $post = Post::factory()->create(['user_id' => $user->id]);
        $this->stamp($post, now());

        Carbon::setTestNow(Carbon::parse('2026-12-25 10:16:01'));
        $this->artisan('zocial:metrics:sample')->assertExitCode(0);

        $row = DB::table('metric_snapshots')
            ->where('resolution', '1m')
            ->where('bucket_at', '2026-12-25 10:15:00')
            ->first();

        $this->assertNotNull($row);
        $this->assertSame(1, (int) $row->posts);
        $this->assertSame(1, (int) DB::table('metric_snapshots')
            ->where('resolution', '1m')
            ->where('bucket_at', '2026-12-25 10:14:00')
            ->value('registrations'));
    }

    public function test_backfill_creates_minute_and_hour_rows_with_null_online(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-25 12:00:00'));

        $user = User::factory()->create();
        $this->stamp($user, Carbon::parse('2026-12-23 10:00:00'));

        $post = Post::factory()->create(['user_id' => $user->id]);
        $this->stamp($post, Carbon::parse('2026-12-23 10:00:30'));

        $this->artisan('zocial:metrics:backfill', ['--days' => 90])->assertExitCode(0);

        $minute = DB::table('metric_snapshots')
            ->where('resolution', '1m')
            ->where('bucket_at', '2026-12-23 10:00:00')
            ->first();

        $this->assertNotNull($minute);
        $this->assertSame(1, (int) $minute->registrations);
        $this->assertSame(1, (int) $minute->posts);
        $this->assertNull($minute->online_users);
        $this->assertNull($minute->online_peak);

        $hour = DB::table('metric_snapshots')
            ->where('resolution', '1h')
            ->where('bucket_at', '2026-12-23 10:00:00')
            ->first();

        $this->assertNotNull($hour);
        $this->assertSame(1, (int) $hour->registrations);
        $this->assertSame(1, (int) $hour->posts);
        $this->assertNull($hour->online_users);

        $before = DB::table('metric_snapshots')->count();

        $this->artisan('zocial:metrics:backfill', ['--days' => 90])->assertExitCode(0);

        $this->assertSame($before, DB::table('metric_snapshots')->count());
        $this->assertSame(1, (int) DB::table('metric_snapshots')->where('resolution', '1m')->where('bucket_at', '2026-12-23 10:00:00')->first()->registrations);
    }

    public function test_backfill_reseed_restores_activity_without_clearing_online(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-25 12:00:00'));

        $user = User::factory()->create();
        $this->stamp($user, Carbon::parse('2026-12-23 10:00:00'));

        $post = Post::factory()->create(['user_id' => $user->id]);
        $this->stamp($post, Carbon::parse('2026-12-23 10:00:30'));

        $this->artisan('zocial:metrics:backfill', ['--days' => 90])->assertExitCode(0);

        // Simulate the buggy sampler having zeroed the row while keeping
        // its online sample.
        DB::table('metric_snapshots')
            ->where('resolution', '1m')
            ->where('bucket_at', '2026-12-23 10:00:00')
            ->update([
                'registrations' => 0,
                'posts' => 0,
                'likes' => 0,
                'comments' => 0,
                'shares' => 0,
                'online_users' => 7,
                'online_peak' => 7,
            ]);

        $this->artisan('zocial:metrics:backfill', ['--days' => 90, '--reseed' => true])->assertExitCode(0);

        $row = DB::table('metric_snapshots')
            ->where('resolution', '1m')
            ->where('bucket_at', '2026-12-23 10:00:00')
            ->first();

        $this->assertSame(1, (int) $row->registrations);
        $this->assertSame(1, (int) $row->posts);
        $this->assertSame(7, (int) $row->online_users);
        $this->assertSame(7, (int) $row->online_peak);
        $this->assertSame(1, DB::table('metric_snapshots')
            ->where('resolution', '1m')
            ->where('bucket_at', '2026-12-23 10:00:00')
            ->count());
    }

    public function test_rollup_aggregates_minutes_into_hours_and_deletes_them(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-03-01 12:00:00'));

        for ($i = 0; $i < 6; $i++) {
            DB::table('metric_snapshots')->insert([
                'resolution' => '1m',
                'bucket_at' => Carbon::parse('2026-11-01 10:00:00')->addMinutes($i),
                'online_users' => 2 + $i * 2,
                'online_peak' => 2 + $i * 2,
                'registrations' => 1,
                'posts' => 2,
                'likes' => 3,
                'comments' => 4,
                'shares' => 5,
            ]);
        }

        $this->artisan('zocial:metrics:rollup')->assertExitCode(0);

        $hour = DB::table('metric_snapshots')
            ->where('resolution', '1h')
            ->where('bucket_at', '2026-11-01 10:00:00')
            ->first();

        $this->assertNotNull($hour);
        $this->assertSame(6, (int) $hour->registrations);
        $this->assertSame(12, (int) $hour->posts);
        $this->assertSame(18, (int) $hour->likes);
        $this->assertSame(24, (int) $hour->comments);
        $this->assertSame(30, (int) $hour->shares);
        $this->assertSame(12, (int) $hour->online_peak);
        $this->assertSame(7, (int) $hour->online_users); // average of 2,4,6,8,10,12

        $this->assertSame(0, DB::table('metric_snapshots')
            ->where('resolution', '1m')
            ->where('bucket_at', '>=', '2026-11-01 10:00:00')
            ->where('bucket_at', '<', '2026-11-01 11:00:00')
            ->count());

        // Second run is a no-op.
        $this->artisan('zocial:metrics:rollup')->assertExitCode(0);
        $this->assertSame(1, DB::table('metric_snapshots')->where('resolution', '1h')->count());
    }

    // TASK-213 — summary ------------------------------------------------

    public function test_summary_matches_direct_database_counts(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-25 12:00:00'));

        $today = User::factory()->create();
        $today->last_seen_at = now()->subHour();
        $today->save();
        $this->stamp($today, now()->subHours(2));

        $week = User::factory()->create(['last_seen_at' => null]);
        $this->stamp($week, now()->subDays(3));
        $month = User::factory()->create(['last_seen_at' => null]);
        $this->stamp($month, now()->subDays(20));
        $older = User::factory()->create(['last_seen_at' => null]);
        $this->stamp($older, now()->subDays(400));

        $post = Post::factory()->create(['user_id' => $today->id]);
        $this->stamp($post, now()->subHours(1));

        $oldPost = Post::factory()->create(['user_id' => $today->id]);
        $this->stamp($oldPost, now()->subDays(10));

        $comment = Comment::factory()->create(['post_id' => $post->id, 'user_id' => $today->id]);
        $this->stamp($comment, now()->subMinutes(5));

        Like::create([
            'user_id' => $today->id,
            'likeable_id' => $post->id,
            'likeable_type' => $post->getMorphClass(),
        ]);

        Share::create(['user_id' => $today->id, 'post_id' => $post->id]);

        $summary = app(MetricsService::class)->summary();

        $this->assertSame(User::count(), $summary['users']['total']);
        $this->assertSame(1, $summary['users']['new_today']);
        $this->assertSame(2, $summary['users']['new_week']);
        $this->assertSame(3, $summary['users']['new_month']);
        $this->assertSame(1, $summary['users']['active_24h']);
        $this->assertSame(2, $summary['posts']['total']);
        $this->assertSame(1, $summary['posts']['today']);
        $this->assertSame(0, $summary['posts']['pending']);
        $this->assertSame(0, $summary['posts']['rejected']);
        $this->assertSame(1, $summary['comments']['total']);
        $this->assertSame(1, $summary['comments']['today']);
        $this->assertSame(1, $summary['likes']['total']);
        $this->assertSame(1, $summary['shares']['total']);
    }

    // TASK-214 — time series ---------------------------------------------

    public function test_series_returns_gaps_as_nulls_and_peak_with_timestamp(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-25 12:30:00'));

        for ($i = 0; $i < 30; $i++) {
            DB::table('metric_snapshots')->insert([
                'resolution' => '1m',
                'bucket_at' => Carbon::parse('2026-12-25 12:00:00')->addMinutes($i),
                'online_users' => 100 + $i,
                'online_peak' => 100 + $i,
                'registrations' => 1,
                'posts' => 0,
                'likes' => 0,
                'comments' => 0,
                'shares' => 0,
            ]);
        }

        $data = app(TimeSeriesService::class)->get('1h', 'registrations');

        $this->assertSame('1 minute', $data['bucket_interval']);
        $this->assertCount(61, $data['points']); // 11:30..12:30 inclusive
        $this->assertNull($data['points'][0]['value']); // 11:30 gap
        $this->assertSame(1, $data['points'][30]['value']); // 12:00
        $this->assertNull($data['points'][60]['value']); // 12:30 gap
        $this->assertSame(30, $data['totals']['registrations']);
        $this->assertSame(1, $data['peak']['value']);
        $this->assertSame('2026-12-25T12:00:00+00:00', $data['peak']['bucket']);
        $this->assertSame(129, $data['online_peak']['value']);
        $this->assertStringContainsString('12:29', $data['online_peak']['bucket']);
    }

    public function test_series_maps_ranges_to_intervals_and_validates_custom_ranges(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-25 12:30:00'));

        $this->assertSame('5 minutes', app(TimeSeriesService::class)->get('6h', 'posts')['bucket_interval']);
        $this->assertCount(73, app(TimeSeriesService::class)->get('6h', 'posts')['points']);
        $this->assertSame('15 minutes', app(TimeSeriesService::class)->get('24h', 'posts')['bucket_interval']);
        $this->assertSame('1 hour', app(TimeSeriesService::class)->get('7d', 'posts')['bucket_interval']);

        $custom = app(TimeSeriesService::class)->get(
            'custom',
            'shares',
            '2026-12-25T12:00:00+00:00',
            '2026-12-25T12:10:00+00:00',
        );

        $this->assertSame('1 minute', $custom['bucket_interval']);
        $this->assertCount(11, $custom['points']);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(TimeSeriesService::class)->get('custom', 'posts', null, null);
    }

    // TASK-215 — endpoints -----------------------------------------------

    public function test_owner_can_read_summary_live_and_series(): void
    {
        $this->provisionAndLoginOwner();

        $this->adminCall('GET', '/api/summary')
            ->assertOk()
            ->assertJsonStructure([
                'generated_at',
                'data' => ['users' => ['total', 'online'], 'posts' => ['total', 'today', 'pending', 'rejected']],
            ]);

        $this->adminCall('GET', '/api/live')
            ->assertOk()
            ->assertJsonStructure(['generated_at', 'online', 'registrations', 'posts', 'comments', 'likes', 'shares', 'activity']);

        $this->adminCall('GET', '/api/series?range=24h&metric=posts')
            ->assertOk()
            ->assertJsonPath('data.metric', 'posts')
            ->assertJsonPath('data.bucket_interval', '15 minutes')
            ->assertJsonStructure(['data' => ['points', 'totals', 'online_peak', 'online_lowest']]);
    }

    public function test_custom_range_requires_from_and_to(): void
    {
        $this->provisionAndLoginOwner();

        $this->adminCall('GET', '/api/series?range=custom&metric=posts')
            ->assertStatus(422);

        $this->adminCall('GET', '/api/series?range=24h&metric=bogus')
            ->assertStatus(422);
    }

    public function test_guests_and_social_users_are_rejected_on_admin_endpoints(): void
    {
        $guest = $this->adminCall('GET', '/api/summary');
        $this->assertTrue(in_array($guest->status(), [302, 401], true), 'guest should be denied, got '.$guest->status());

        $user = User::factory()->create();
        $this->actingAs($user);

        $owner = $this->adminCall('GET', '/api/summary');
        $this->assertTrue(in_array($owner->status(), [302, 401], true), 'social user should be denied, got '.$owner->status());
    }
}