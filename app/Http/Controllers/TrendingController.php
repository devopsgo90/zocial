<?php

namespace App\Http\Controllers;

use App\Http\Resources\PostResource;
use App\Services\TrendingService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** TASK-143: /trending — fuller list of posts by 24 h engagement velocity. */
class TrendingController extends Controller
{
    public function __construct(private readonly TrendingService $trending)
    {
    }

    public function index(Request $request): Response
    {
        $posts = $this->trending->posts($request->user(), 25);

        return Inertia::render('Trending/Index', [
            'posts' => json_decode(json_encode(PostResource::collection($posts)->resolve($request)), true),
        ]);
    }
}
