<?php

namespace App\Http\Controllers;

use App\Http\Resources\PostResource;
use App\Services\RecentViewService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * TASK-273 (S1): /recent — recently viewed posts from the Redis history.
 * Ordering and visibility are owned by RecentViewService; this controller
 * only adds the per-card "viewed N ago" stamps (pivot-free, best effort).
 */
class RecentPostController extends Controller
{
    public function index(Request $request, RecentViewService $recent): Response
    {
        $user = $request->user();

        $posts = $recent->visible($user, 24);
        $stamps = $recent->viewedAt($user);

        $payload = json_decode(json_encode([
            'data' => PostResource::collection(collect($posts)),
        ]), true);

        foreach ($payload['data'] as &$row) {
            $row['viewed_at'] = isset($stamps[$row['id']])
                ? date('c', $stamps[$row['id']])
                : null;
        }
        unset($row);

        return Inertia::render('Recent/Index', [
            'title' => 'Recently viewed',
            'posts' => $payload,
        ]);
    }
}
