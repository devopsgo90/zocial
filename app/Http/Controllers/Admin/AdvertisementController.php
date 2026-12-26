<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdvertisementRequest;
use App\Models\AdDailyStat;
use App\Models\Advertisement;
use App\Services\AdDeliveryService;
use App\Services\AdMediaService;
use App\Services\AuditLogger;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Owner advertisement CRUD (TASK-238).
 *
 * The list exposes the derived state from the Advertisement model (Paused,
 * Scheduled, Expired, Running) with filters; mutations store ad media through
 * AdMediaService and write an admin_audit_logs row. Updates replace the media
 * file only when the form includes one; the previous file is deleted after a
 * successful update. Delete is a soft delete plus media cleanup.
 */
class AdvertisementController extends Controller
{
    private const STATES = ['running', 'scheduled', 'expired', 'paused'];

    private const PLACEMENTS = ['feed_banner', 'feed_video', 'sidebar_banner', 'explore_banner'];

    public function index(Request $request): Response
    {
        $state = (string) $request->query('state', 'all');
        $placement = (string) $request->query('placement', 'all');

        if (! in_array($state, ['all', ...self::STATES], true)) {
            $state = 'all';
        }

        if (! in_array($placement, ['all', ...self::PLACEMENTS], true)) {
            $placement = 'all';
        }

        $query = Advertisement::query()
            ->when($state !== 'all', fn (Builder $q) => $this->applyState($q, $state))
            ->when($placement !== 'all', fn (Builder $q) => $q->where('placement', $placement))
            ->latest('starts_at');

        $ads = $query->paginate(20)->withQueryString();

        $counts = ['all' => Advertisement::count()];
        foreach (self::STATES as $state) {
            $counts[$state] = $this->applyState(Advertisement::query(), $state)->count();
        }

        return Inertia::render('Admin/Ads/Index', [
            'title' => 'Advertisements',
            'ads' => $ads->getCollection()->map(fn (Advertisement $ad) => $this->payload($ad))->values(),
            'pagination' => [
                'current_page' => $ads->currentPage(),
                'last_page' => $ads->lastPage(),
                'per_page' => $ads->perPage(),
                'total' => $ads->total(),
                'from' => $ads->firstItem(),
                'to' => $ads->lastItem(),
                'first' => $ads->url(1),
                'prev' => $ads->previousPageUrl(),
                'next' => $ads->nextPageUrl(),
                'last' => $ads->url($ads->lastPage()),
            ],
            'filters' => ['state' => $state, 'placement' => $placement],
            'counts' => $counts,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Admin/Ads/Create', [
            'title' => 'New advertisement',
        ]);
    }

    public function store(AdvertisementRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $media = $request->hasFile('media')
            ? app(AdMediaService::class)->store($request->file('media'))
            : null;

        try {
            $ad = Advertisement::create($this->attributes($data, $media, $request->boolean('is_active')));
        } catch (\Throwable $e) {
            if ($media) {
                app(AdMediaService::class)->delete($media['path']);
            }

            throw $e;
        }

        AuditLogger::record('ads.created', auth('owner')->user(), Advertisement::class, $ad->id, [
            'format' => $ad->format->value,
            'placement' => $ad->placement->value,
            'state' => $ad->state->value,
        ]);

        app(AdDeliveryService::class)->flush();

        return redirect()->route('admin.ads.edit', $ad)->with('success', 'Advertisement created.');
    }

    public function edit(Advertisement $advertisement): Response
    {
        return Inertia::render('Admin/Ads/Edit', [
            'title' => 'Edit advertisement #'.$advertisement->id,
            'ad' => $this->payload($advertisement),
        ]);
    }

    public function update(AdvertisementRequest $request, Advertisement $advertisement): RedirectResponse
    {
        $data = $request->validated();
        $media = $request->hasFile('media')
            ? app(AdMediaService::class)->store($request->file('media'))
            : null;
        $oldPath = $advertisement->media_path;

        try {
            $advertisement->update($this->attributes($data, $media, $request->boolean('is_active')));
        } catch (\Throwable $e) {
            if ($media) {
                app(AdMediaService::class)->delete($media['path']);
            }

            throw $e;
        }

        if ($media && $oldPath && $oldPath !== $media['path']) {
            app(AdMediaService::class)->delete($oldPath);
        }

        AuditLogger::record('ads.updated', auth('owner')->user(), Advertisement::class, $advertisement->id, [
            'media_replaced' => $media !== null,
            'is_active' => $request->boolean('is_active'),
        ]);

        app(AdDeliveryService::class)->flush();

        return back()->with('success', 'Advertisement updated.');
    }

    public function destroy(Advertisement $advertisement): RedirectResponse
    {
        $path = $advertisement->media_path;
        $title = $advertisement->title;

        $advertisement->delete();

        if ($path) {
            app(AdMediaService::class)->delete($path);
        }

        AuditLogger::record('ads.deleted', auth('owner')->user(), Advertisement::class, $advertisement->id, [
            'title' => $title,
            'media_path' => $path,
        ]);

        app(AdDeliveryService::class)->flush();

        return redirect()->route('admin.ads.index')->with('success', 'Advertisement deleted.');
    }

    public function updateStatus(Request $request, Advertisement $advertisement): RedirectResponse
    {
        $request->validate(['is_active' => ['required', 'boolean']]);
        $isActive = $request->boolean('is_active');

        $advertisement->update(['is_active' => $isActive]);

        AuditLogger::record('ads.status', auth('owner')->user(), Advertisement::class, $advertisement->id, [
            'is_active' => $isActive,
        ]);

        app(AdDeliveryService::class)->flush();

        return back()->with('success', $isActive ? 'Advertisement activated.' : 'Advertisement deactivated.');
    }

    /**
     * Owner-only media streaming used by the edit form (TASK-239 extends this
     * into a placement preview). The file is on the private media disk; the
     * route itself is behind the owner middleware.
     */
    public function media(Advertisement $advertisement)
    {
        $path = $advertisement->media_path;

        // Same defence-in-depth as the user-site stream: traversal-shaped or
        // off-prefix paths (corrupted rows) 404 instead of throwing.
        abort_if($path === null || ! str_starts_with($path, 'ads/'), 404);

        abort_if(! Storage::disk('media')->exists($path), 404);

        return Storage::disk('media')->response($path, null, [
            'Content-Type' => $advertisement->mime_type ?: 'application/octet-stream',
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * TASK-242: performance report for one advertisement (plan B.6
     * "Reporting"). Every number comes from ad_daily_stats: the totals are
     * the sum of the same rows that feed the chart, so page and table can
     * never disagree. CTR is clicks / impressions as a percentage; null when
     * nothing was impressed yet (rendered as an em dash, never 0 %).
     *
     * Day buckets are zero-filled from the first counted day through today
     * while that window is <= 400 days; a longer history falls back to
     * data-only days so the payload cannot explode — the totals stay over
     * all rows either way because they are summed from the table, not the
     * chart.
     */
    public function performance(Advertisement $advertisement): Response
    {
        $rows = AdDailyStat::query()
            ->where('advertisement_id', $advertisement->id)
            ->orderBy('date')
            ->get();

        $impressions = (int) $rows->sum('impressions');
        $clicks = (int) $rows->sum('clicks');

        return Inertia::render('Admin/Ads/Performance', [
            'title' => 'Ad performance',
            'ad' => $this->payload($advertisement),
            'totals' => [
                'impressions' => $impressions,
                'clicks' => $clicks,
                'ctr' => $impressions > 0 ? round($clicks / $impressions * 100, 2) : null,
            ],
            'series' => $this->performanceSeries($rows),
        ]);
    }

    /**
     * @param  Collection<int, AdDailyStat>  $rows
     * @return list<array{bucket: string, impressions: int, clicks: int, ctr: float|null}>
     */
    private function performanceSeries($rows): array
    {
        if ($rows->isEmpty()) {
            return [];
        }

        $byDate = $rows->mapWithKeys(fn (AdDailyStat $row): array => [
            $row->date->toDateString() => $row,
        ]);

        $first = $byDate->keys()->first();
        $last = now()->toDateString();
        $span = Carbon::parse($first)->diffInDays($last);

        if ($span <= 400) {
            $dates = collect(CarbonPeriod::create($first, '1 day', $last))
                ->map(fn (Carbon $day): string => $day->toDateString())
                ->all();
        } else {
            $dates = $byDate->keys()->all();
        }

        return array_map(fn (string $date): array => [
            'bucket' => $date,
            'impressions' => $byDate[$date]?->impressions ?? 0,
            'clicks' => $byDate[$date]?->clicks ?? 0,
            'ctr' => ($impressed = $byDate[$date]?->impressions ?? 0) > 0
                ? round(($byDate[$date]->clicks / $impressed) * 100, 2)
                : null,
        ], $dates);
    }

    private function attributes(array $data, ?array $media, bool $isActive): array
    {
        $attributes = [
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'format' => $data['format'],
            'placement' => $data['placement'],
            'destination_url' => $data['destination_url'],
            'starts_at' => $data['starts_at'],
            'ends_at' => $data['ends_at'] ?: null,
            'is_active' => $isActive,
        ];

        if ($media) {
            $attributes = array_merge($attributes, [
                'media_path' => $media['path'],
                'mime_type' => $media['mime_type'],
                'file_size' => $media['file_size'],
                'width' => $media['width'],
                'height' => $media['height'],
                'duration_seconds' => $media['duration_seconds'],
            ]);
        }

        return $attributes;
    }

    private function payload(Advertisement $ad): array
    {
        return [
            'id' => $ad->id,
            'title' => $ad->title,
            'description' => $ad->description,
            'format' => $ad->format?->value ?? $ad->format,
            'placement' => $ad->placement?->value ?? $ad->placement,
            'state' => $ad->state->value,
            'state_label' => $ad->state->label(),
            'is_active' => (bool) $ad->is_active,
            'starts_at' => $ad->starts_at?->toIso8601String(),
            'ends_at' => $ad->ends_at?->toIso8601String(),
            'destination_url' => $ad->destination_url,
            'media_url' => route('admin.ads.media', $ad),
            'mime_type' => $ad->mime_type,
            'file_size' => $ad->file_size,
            'width' => $ad->width,
            'height' => $ad->height,
            'duration_seconds' => $ad->duration_seconds,
        ];
    }

    private function applyState(Builder $query, string $state): Builder
    {
        if ($state === 'paused') {
            $query->where('is_active', false);
        } elseif ($state === 'scheduled') {
            $query->where('is_active', true)->where('starts_at', '>', now());
        } elseif ($state === 'expired') {
            $query->where('is_active', true)
                ->whereNotNull('ends_at')
                ->where('ends_at', '<=', now());
        } else { // running
            $query->where('is_active', true)
                ->where('starts_at', '<=', now())
                ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()));
        }

        return $query;
    }
}
