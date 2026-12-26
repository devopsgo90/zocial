<?php

namespace App\Http\Controllers\Ads;

use App\Enums\AdPlacement;
use App\Http\Controllers\Controller;
use App\Models\Advertisement;
use App\Services\AdDeliveryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * TASK-243: user-site ad endpoints (plan B.6 "Delivery").
 *
 * GET /ads/serve?placement= answers only with ads that are eligible RIGHT
 * NOW (AdDeliveryService: active AND started AND not ended, 30 s cache,
 * rotation) — scheduled/expired/paused creatives simply are not in the
 * list, so the frontend never has to filter. GET /ads/{ad}/media streams the
 * private-disk creative only while the ad is running: the same creative
 * 404s before its start and after its end (and for paused/soft-deleted
 * rows), so a bookmarked media URL cannot extend a campaign.
 *
 * Both sit on the user host behind auth; responses carry the tracking URLs
 * from TASK-241 (impression beacon + click redirect) so a card is fully
 * described by one serve call.
 */
class AdServeController extends Controller
{
    public function serve(Request $request, AdDeliveryService $delivery): JsonResponse
    {
        $placement = (string) $request->query('placement', '');

        $valid = array_map(fn (AdPlacement $case): string => $case->value, AdPlacement::cases());
        abort_unless(in_array($placement, $valid, true), 422, 'Unknown ad placement.');

        $count = min(max((int) $request->query('count', '1'), 1), 5);

        $ads = array_map(fn (array $ad): array => $ad + [
            'media_url' => route('ads.media', $ad['id']),
            'click_url' => route('ads.click', $ad['id']),
            'impression_url' => route('ads.impression', $ad['id']),
        ], $delivery->forPlacement($placement, $count));

        return response()->json(['ads' => $ads]);
    }

    public function media(Advertisement $advertisement)
    {
        // Query-time gate: the file exists to viewers only while the ad runs.
        abort_unless($advertisement->isRunning(), 404);

        $path = $advertisement->media_path;

        // Defence in depth: a corrupted/hand-edited row must 404, never
        // surface a filesystem error (flysystem throws PathTraversalDetected
        // from exists() before abort_if can see it).
        abort_if($path === null || ! str_starts_with($path, 'ads/'), 404);

        abort_if(! Storage::disk('media')->exists($path), 404);

        return Storage::disk('media')->response($path, null, [
            'Content-Type' => $advertisement->mime_type ?: 'application/octet-stream',
            'Content-Disposition' => 'inline',
            // Private + short: a creative that ends within the max-age window
            // stops being fetchable shortly after, never for days.
            'Cache-Control' => 'private, max-age=60',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
