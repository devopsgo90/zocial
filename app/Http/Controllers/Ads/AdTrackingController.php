<?php

namespace App\Http\Controllers\Ads;

use App\Http\Controllers\Controller;
use App\Models\Advertisement;
use App\Services\AdTrackingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * TASK-241: user-site ad tracking endpoints (plan B.6 "Tracking").
 *
 * Both routes sit on the user host behind auth + a per-viewer throttle.
 * The impression endpoint is a GET beacon (fire-and-forget from
 * `fetch(..., { keepalive: true })` or an Image src) returning 204 with no
 * body; the 30-minute per-viewer dedupe lives in AdTrackingService, so
 * double fires from the same client cost one count.
 *
 * The click endpoint records the click, then redirects 302 to the
 * destination stored on the advertisement row — the destination is NEVER
 * read from the query string, so the endpoint cannot be turned into an open
 * redirect. The scheme is re-checked at redirect time (http/https only) even
 * though validation ran at save time: stored data must never surprise the
 * redirect (plan B.8 "Open redirect via ads").
 *
 * Both endpoints 404 unless the ad is currently running: a stale beacon or
 * a bookmarked click URL can never inflate the stats of an
 * expired/paused/scheduled creative.
 */
class AdTrackingController extends Controller
{
    public function impression(Request $request, Advertisement $advertisement, AdTrackingService $tracking): Response
    {
        abort_unless($advertisement->isRunning(), 404);

        $viewerKey = (int) $request->user()->getAuthIdentifier();
        $tracking->recordImpression($advertisement, $viewerKey);

        // 204: beacons do not need a body, and the response must not be
        // cached or the client-side dedupe and this one would drift.
        return response(status: 204);
    }

    public function click(Advertisement $advertisement, AdTrackingService $tracking): RedirectResponse
    {
        abort_unless($advertisement->isRunning(), 404);

        $destination = (string) $advertisement->destination_url;
        $scheme = strtolower((string) parse_url($destination, PHP_URL_SCHEME));

        abort_unless(in_array($scheme, ['http', 'https'], true), 404);

        $tracking->recordClick($advertisement);

        return redirect()->away($destination);
    }
}
