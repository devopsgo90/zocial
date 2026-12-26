<?php

namespace Tests\Feature\Admin;

use App\Models\OwnerAccount;
use App\Models\User;
use App\Services\AdminRuntimeSettings;
use App\Services\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * TASK-252/253/254 — analytics values equal the aggregated metric snapshots,
 * the system-activity viewer + health panel, and the runtime settings hub
 * with its IP allowlist effect.
 */
class AdminAnalyticsSystemTest extends TestCase
{
    use RefreshDatabase;

    private function loginOwner(): void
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

    private function admin(string $method, string $path, array $data = [], string $ip = '127.0.0.1'): TestResponse
    {
        return $this->call($method, 'http://'.config('admin.domain').$path, $data, [], [], ['REMOTE_ADDR' => $ip]);
    }

    private function pageProps(TestResponse $response): array
    {
        return $response->original->getData()['page']['props'];
    }

    private function snapshot(string $bucket, array $values): void
    {
        DB::table('metric_snapshots')->insert(array_merge([
            'resolution' => '1m',
            'bucket_at' => $bucket,
            'online_users' => 1,
            'online_peak' => 1,
            'registrations' => 0,
            'posts' => 0,
            'likes' => 0,
            'comments' => 0,
            'shares' => 0,
        ], $values));
    }

    // ---- TASK-252 ---------------------------------------------------------

    public function test_analytics_requires_owner_and_rejects_unknown_ranges(): void
    {
        // Named admin.api.*, JSON surface: guests get 401, not a redirect.
        $this->admin('GET', '/api/analytics')->assertUnauthorized();
        $this->loginOwner();
        $this->admin('GET', '/api/analytics?range=5f')->assertStatus(422);
        $this->admin('GET', '/api/analytics?range=custom')->assertStatus(422);
    }

    public function test_analytics_totals_equal_the_snapshot_sums_per_period(): void
    {
        $this->loginOwner();

        // Current period (last hour, aligned away from the trailing partial
        // bucket) and the previous-period comparison window stays empty.
        $this->snapshot(now()->subMinutes(15)->toDateTimeString(), ['registrations' => 2, 'posts' => 5, 'likes' => 9, 'comments' => 4, 'shares' => 1]);
        $this->snapshot(now()->subMinutes(40)->toDateTimeString(), ['registrations' => 1, 'posts' => 2, 'likes' => 3, 'comments' => 1, 'shares' => 0]);
        $this->snapshot(now()->subMinutes(70)->toDateTimeString(), ['registrations' => 4, 'posts' => 8, 'likes' => 10, 'comments' => 2, 'shares' => 3]);

        $payload = $this->admin('GET', '/api/analytics?range=24h')->assertOk()->json();

        // All three buckets fall inside the last 24 h → current totals, and
        // the previous 24–48 h window is empty by comparison.
        $this->assertSame(7, $payload['blocks']['registrations']['total']);
        $this->assertSame(0, $payload['blocks']['registrations']['previous_total']);
        $this->assertSame(15, $payload['blocks']['posts']['total']);
        $this->assertSame(22, $payload['blocks']['likes']['total']);
        $this->assertSame(22 + 7 + 4, $payload['engagement']['total'], 'engagement = likes+comments+shares');
    }

    public function test_analytics_custom_range_and_inequality_guard(): void
    {
        $this->loginOwner();

        $this->snapshot(now()->subDays(3)->startOfHour()->addMinutes(15)->toDateTimeString(), ['likes' => 6]);

        $payload = $this->admin('GET', '/api/analytics?range=custom&from='.urlencode(now()->subDays(4)->toDateString())
            .'&to='.urlencode(now()->subDays(2)->toDateString()))->assertOk()->json();

        $this->assertSame(6, $payload['blocks']['likes']['total']);

        $this->admin('GET', '/api/analytics?range=custom&from='.urlencode(now()->toDateString())
            .'&to='.urlencode(now()->subWeek()->toDateString()))
            ->assertStatus(422);
    }

    // ---- TASK-253 ---------------------------------------------------------

    public function test_system_activity_viewer_filters_audit_log(): void
    {
        $this->loginOwner();
        $owner = OwnerAccount::where('email', 'owner@example.com')->firstOrFail();

        AuditLogger::record('ads.created', $owner, 'ad', 7, ['title' => 'x']);
        AuditLogger::record('users.suspended', $owner, User::class, 3, ['reason' => 'abuse']);

        $props = $this->pageProps($this->admin('GET', '/system-activity'));
        $this->assertGreaterThanOrEqual(3, $props['pagination']['total']); // includes owner.login

        $props = $this->pageProps($this->admin('GET', '/system-activity?action=users.'));
        $this->assertSame(['users.suspended'], array_column($props['logs'], 'action'));

        $props = $this->pageProps($this->admin('GET', '/system-activity?target=7'));
        $this->assertSame(['ads.created'], array_column($props['logs'], 'action'));

        $props = $this->pageProps($this->admin('GET', '/system-activity?from='.urlencode(now()->addDay()->toDateString())));
        $this->assertSame([], array_column($props['logs'], 'action'));
    }

    public function test_health_panel_reports_services_queue_and_disk(): void
    {
        $this->loginOwner();

        DB::table('jobs')->insert([
            'queue' => 'default', 'payload' => '{}', 'attempts' => 0,
            'reserved_at' => null, 'available_at' => time(), 'created_at' => time(),
        ]);

        $json = $this->admin('GET', '/api/system-health')->assertOk()->json();

        $this->assertTrue($json['checks']['database']);
        $this->assertTrue($json['checks']['redis']);
        $this->assertSame(1, $json['queue']['pending']);
        $this->assertSame(0, $json['queue']['failed_total']);
        $this->assertIsInt($json['disk']['total_bytes']);
        $this->assertGreaterThan(0, $json['disk']['used_percent']);
        $this->assertSame(120, $json['presence']['online_timeout_seconds']);
    }

    // ---- TASK-254 ---------------------------------------------------------

    public function test_settings_page_merges_config_defaults_and_persists_overrides(): void
    {
        $this->loginOwner();

        $props = $this->pageProps($this->admin('GET', '/settings'));
        $this->assertSame(120, $props['settings']['online_timeout']); // config default
        $this->assertSame(5 * 1024 * 1024, $props['settings']['ads']['banner_max_bytes']);

        $this->admin('POST', '/settings', [
            'poll_online' => 20, 'poll_activity' => 25, 'poll_charts' => 90,
            'online_timeout' => 90,
            'banner_max_mb' => '2.5', 'video_max_mb' => '30', 'video_max_seconds' => 45,
            'total_quota_gb' => '4', 'impression_dedupe_minutes' => 45, 'feed_every_n_posts' => 6,
            'ip_allowlist' => '198.51.100.7, 203.0.113.9',
        ])->assertRedirect();

        $props = $this->pageProps($this->admin('GET', '/settings'));
        $this->assertSame(90, $props['settings']['online_timeout']);
        $this->assertSame(20, $props['settings']['poll']['online']);
        $this->assertSame((int) (2.5 * 1024 * 1024), $props['settings']['ads']['banner_max_bytes']);
        $this->assertSame(2700, $props['settings']['ads']['impression_dedupe_seconds']);
        $this->assertSame(6, $props['settings']['ads']['feed_every_n_posts']);
        $this->assertSame(['198.51.100.7', '203.0.113.9'], $props['settings']['ip_allowlist']);

        // The override reaches the real consumers.
        $this->assertSame(90, AdminRuntimeSettings::onlineTimeout());
        $this->assertSame(6, (int) AdminRuntimeSettings::ad('feed_every_n_posts'));
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'settings.updated']);
    }

    public function test_settings_validation_rejects_bad_ips_and_out_of_range_numbers(): void
    {
        $this->loginOwner();

        $this->admin('POST', '/settings', [
            'poll_online' => 10, 'poll_activity' => 15, 'poll_charts' => 60,
            'online_timeout' => 90,
            'banner_max_mb' => '5', 'video_max_mb' => '50', 'video_max_seconds' => 60,
            'total_quota_gb' => '5', 'impression_dedupe_minutes' => 30, 'feed_every_n_posts' => 8,
            'ip_allowlist' => "198.51.100.7\nnot-an-ip",
        ])->assertStatus(422);

        $this->admin('POST', '/settings', [
            'poll_online' => 1, // below min 5
            'poll_activity' => 15, 'poll_charts' => 60,
            'online_timeout' => 90,
            'banner_max_mb' => '5', 'video_max_mb' => '50', 'video_max_seconds' => 60,
            'total_quota_gb' => '5', 'impression_dedupe_minutes' => 30, 'feed_every_n_posts' => 8,
            'ip_allowlist' => '',
        ])->assertSessionHasErrors('poll_online');
    }

    public function test_saved_ip_allowlist_enforces_host_access(): void
    {
        $this->loginOwner();

        $this->admin('POST', '/settings', [
            'poll_online' => 10, 'poll_activity' => 15, 'poll_charts' => 60,
            'online_timeout' => 90,
            'banner_max_mb' => '5', 'video_max_mb' => '50', 'video_max_seconds' => 60,
            'total_quota_gb' => '5', 'impression_dedupe_minutes' => 30, 'feed_every_n_posts' => 8,
            'ip_allowlist' => '198.51.100.7',
        ])->assertRedirect();

        // Non-allowlisted origin: 404 (host boundary style denial).
        $this->admin('GET', '/dashboard', [], '198.51.100.99')->assertNotFound();
        // Allowlisted origin passes.
        $this->admin('GET', '/dashboard', [], '198.51.100.7')->assertOk();
        // Loopback stays implicitly allowed.
        $this->admin('GET', '/dashboard', [], '127.0.0.1')->assertOk();

        // Clearing the list disables the allowlist again.
        $this->admin('POST', '/settings', [
            'poll_online' => 10, 'poll_activity' => 15, 'poll_charts' => 60,
            'online_timeout' => 90,
            'banner_max_mb' => '5', 'video_max_mb' => '50', 'video_max_seconds' => 60,
            'total_quota_gb' => '5', 'impression_dedupe_minutes' => 30, 'feed_every_n_posts' => 8,
            'ip_allowlist' => '',
        ]);

        $this->admin('GET', '/dashboard', [], '198.51.100.99')->assertOk();
    }
}
