<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminRuntimeSettings;
use App\Services\Metrics\TimeSeriesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * TASK-252 — analytics page: registration trend, daily posts, engagement
 * (likes + comments + shares) and daily likes, with date filters and a
 * previous-period comparison.
 *
 * Values are NOT computed here: every point comes straight from
 * TimeSeriesService — the same aggregated metrics surface the monitoring
 * charts use — so "values equal aggregated metrics" holds by construction
 * and the tests assert the page against the service/DB directly.
 */
class AnalyticsController extends Controller
{
    private const PRESETS = ['24h', '7d', '30d', '90d'];

    private const METRICS = ['registrations', 'posts', 'likes', 'comments', 'shares'];

    public function index(): Response
    {
        return Inertia::render('Admin/Analytics', [
            'title' => 'Analytics',
            'poll' => AdminRuntimeSettings::poll()['charts'],
        ]);
    }

    public function data(Request $request, TimeSeriesService $series): JsonResponse
    {
        [$from, $to, $label] = $this->window($request);

        $blocks = [];

        foreach (self::METRICS as $metric) {
            $current = $series->get('custom', $metric, $from->toIso8601String(), $to->toIso8601String());
            $previous = $series->get('custom', $metric, $from->copy()->subDays($from->diffInDays($to) + 1)->toIso8601String(), $from->toIso8601String());

            $blocks[$metric] = [
                'points' => $current['points'],
                'total' => (int) ($current['totals'][$metric] ?? 0),
                'previous_total' => (int) ($previous['totals'][$metric] ?? 0),
                'bucket_interval' => $current['bucket_interval'],
            ];
        }

        // Engagement merges the three activity metrics per bucket.
        $merged = [];
        foreach (['likes', 'comments', 'shares'] as $metric) {
            foreach ($blocks[$metric]['points'] as $point) {
                $merged[$point['bucket']] ??= ['bucket' => $point['bucket'], 'likes' => 0, 'comments' => 0, 'shares' => 0];
                $merged[$point['bucket']][$metric] = (int) ($point['value'] ?? 0);
                $merged[$point['bucket']]['value'] = ($merged[$point['bucket']]['value'] ?? 0) + (int) ($point['value'] ?? 0);
            }
        }
        ksort($merged);

        $engagementTotal = array_sum(array_map(fn (array $b): int => $b['total'], array_intersect_key($blocks, array_flip(['likes', 'comments', 'shares']))));
        $engagementPrev = array_sum(array_map(fn (array $b): int => $b['previous_total'], array_intersect_key($blocks, array_flip(['likes', 'comments', 'shares']))));

        return response()->json([
            'range' => ['label' => $label, 'from' => $from->toIso8601String(), 'to' => $to->toIso8601String()],
            'generated_at' => now()->toIso8601String(),
            'blocks' => array_intersect_key($blocks, array_flip(['registrations', 'posts', 'likes'])),
            'engagement' => [
                'points' => array_values($merged),
                'total' => $engagementTotal,
                'previous_total' => $engagementPrev,
            ],
            'totals' => ['engagement' => $engagementTotal] + array_map(fn (array $b): int => $b['total'], array_intersect_key($blocks, array_flip(['registrations', 'posts', 'likes']))),
        ]);
    }

    /**
     * @return array{0: Carbon, 1: Carbon, 2: string}
     */
    private function window(Request $request): array
    {
        $range = (string) $request->query('range', '30d');

        if ($range !== 'custom' && ! in_array($range, self::PRESETS, true)) {
            abort(422, 'Unknown range.');
        }

        if ($range !== 'custom') {
            $seconds = ['24h' => 86400, '7d' => 86400 * 7, '30d' => 86400 * 30, '90d' => 86400 * 90][$range];

            return [
                Carbon::parse(now()->subSeconds($seconds))->startOfMinute(),
                now(),
                $range,
            ];
        }

        $data = $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after:from'],
        ]);

        $from = Carbon::parse($data['from'])->startOfDay();
        $to = Carbon::parse($data['to'])->endOfDay()->lessThan(now()) ? Carbon::parse($data['to'])->endOfDay() : now();

        if ($to->lessThan($from)) {
            $to = $from->copy()->endOfDay();
        }

        return [$from, $to, 'custom'];
    }
}
