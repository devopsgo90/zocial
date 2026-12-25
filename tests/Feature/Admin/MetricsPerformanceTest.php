<?php

namespace Tests\Feature\Admin;

use App\Models\Post;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * TASK-220: query count and latency per A3 endpoint, sampler runtime and
 * bundle sizes. Writes measurements to storage/framework/a3-bench.json
 * (gitignored) for docs/performance-notes.md; asserts the p95 budget
 * (<= 150 ms) and keeps the query counts low.
 */
class MetricsPerformanceTest extends TestCase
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

    private function adminCall(string $method, string $path, array $data = []): \Illuminate\Testing\TestResponse
    {
        return $this->call($method, 'http://'.config('admin.domain').$path, $data);
    }

    public function test_endpoints_meet_latency_and_query_budgets(): void
    {
        $this->provisionAndLoginOwner();

        $users = User::factory()->count(60)->create(['last_seen_at' => now()]);
        $ids = $users->pluck('id')->all();

        foreach (range(1, 240) as $i) {
            DB::table('posts')->insert([
                'user_id' => $ids[$i % count($ids)],
                'type' => 'text',
                'content' => "Performance post {$i}",
                'visibility' => 'public',
                'created_at' => now()->subMinutes($i * 2),
                'updated_at' => now()->subMinutes($i * 2),
            ]);
        }

        $postIds = DB::table('posts')->orderBy('id')->limit(120)->pluck('id')->all();

        foreach (range(1, 180) as $i) {
            DB::table('comments')->insert([
                'post_id' => $postIds[$i % count($postIds)],
                'user_id' => $ids[$i % count($ids)],
                'body' => "Performance comment {$i}",
                'created_at' => now()->subMinutes($i),
                'updated_at' => now()->subMinutes($i),
            ]);
        }

        foreach (range(1, 150) as $i) {
            $pair = $i - 1;
            DB::table('likes')->insert([
                'user_id' => $ids[$pair % count($ids)],
                'likeable_id' => $postIds[intdiv($pair, count($ids)) % count($postIds)],
                'likeable_type' => Post::class,
                'created_at' => now()->subMinutes($i),
                'updated_at' => now()->subMinutes($i),
            ]);
        }

        foreach (range(1, 100) as $i) {
            DB::table('shares')->insert([
                'user_id' => $ids[$i % count($ids)],
                'post_id' => $postIds[$i % count($postIds)],
                'created_at' => now()->subMinutes($i),
                'updated_at' => now()->subMinutes($i),
            ]);
        }

        $measure = function (string $path, bool $cold = false): array {
            if ($cold) {
                Cache::flush();
            }

            DB::flushQueryLog();
            DB::enableQueryLog();

            $start = hrtime(true);
            $response = $this->adminCall('GET', $path);
            $ms = (hrtime(true) - $start) / 1e6;

            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            $response->assertOk();

            return ['ms' => round($ms, 2), 'queries' => $queries];
        };

        $iterations = 20;
        $results = [];

        foreach (['/api/summary', '/api/live', '/api/series?range=24h&metric=posts'] as $path) {
            $samples = [];

            for ($i = 0; $i < $iterations; $i++) {
                $samples[] = $measure($path, cold: $path === '/api/summary');
            }

            $sorted = array_column($samples, 'ms');
            sort($sorted);
            $p95 = $sorted[(int) ceil($iterations * 0.95) - 1];

            $results[$path] = [
                'p95_ms' => round($p95, 2),
                'max_ms' => round(max(array_column($samples, 'ms')), 2),
                'avg_ms' => round(array_sum(array_column($samples, 'ms')) / count($samples), 2),
                'queries' => max(array_column($samples, 'queries')),
            ];

            $this->assertLessThanOrEqual(150.0, $p95, "{$path} p95 above 150ms");
            $this->assertLessThanOrEqual(25, $results[$path]['queries'], "{$path} query count above 25");
        }

        // Sampler: five COUNT queries + one upsert, must stay well under a second.
        $sampler = 0.0;
        for ($i = 0; $i < 3; $i++) {
            $start = hrtime(true);
            $this->artisan('zocial:metrics:sample')->assertExitCode(0);
            $sampler += (hrtime(true) - $start) / 1e6;
        }

        $results['sampler'] = ['total_ms_3_runs' => round($sampler, 2), 'avg_ms' => round($sampler / 3, 2)];
        $this->assertLessThan(1000.0, $sampler / 3, 'Sampler average above 1s');

        @mkdir(storage_path('framework'), 0775, true);
        file_put_contents(storage_path('framework/a3-bench.json'), json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }
}