<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\Like;
use App\Models\Post;
use App\Models\Share;
use App\Models\User;
use App\Services\Metrics\MetricsService;
use App\Services\Metrics\PresenceTracker;
use App\Services\Metrics\TimeSeriesService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MetricsController extends Controller
{
    public function summary(MetricsService $metrics): JsonResponse
    {
        return response()->json([
            'generated_at' => now()->toIso8601String(),
            'data' => $metrics->summary(),
        ]);
    }

    public function live(Request $request, PresenceTracker $presence): JsonResponse
    {
        $limit = max(1, min(50, (int) $request->query('limit', 10)));

        $registrations = User::query()
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get(['id', 'username', 'name', 'created_at']);

        $posts = Post::with('user')
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get(['id', 'content', 'user_id', 'created_at']);

        $comments = Comment::with('user')
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get(['id', 'body', 'post_id', 'user_id', 'created_at']);

        $likes = Like::with('user')
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get(['id', 'user_id', 'likeable_id', 'likeable_type', 'created_at']);

        $shares = Share::with('user')
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get(['id', 'post_id', 'user_id', 'created_at']);

        $activity = $registrations->map(fn (User $user) => [
            'type' => 'registration',
            'label' => 'registered',
            'actor' => $user->username,
            'target_type' => 'user',
            'target_id' => $user->id,
            'excerpt' => null,
            'created_at' => $user->created_at,
        ])
            ->merge($posts->map(fn (Post $post) => [
                'type' => 'post',
                'label' => 'posted',
                'actor' => $post->user?->username,
                'target_type' => 'post',
                'target_id' => $post->id,
                'excerpt' => Str::limit((string) $post->content, 160),
                'created_at' => $post->created_at,
            ]))
            ->merge($comments->map(fn (Comment $comment) => [
                'type' => 'comment',
                'label' => 'commented',
                'actor' => $comment->user?->username,
                'target_type' => 'post',
                'target_id' => $comment->post_id,
                'excerpt' => Str::limit((string) $comment->body, 160),
                'created_at' => $comment->created_at,
            ]))
            ->merge($likes->map(fn (Like $like) => [
                'type' => 'like',
                'label' => 'liked',
                'actor' => $like->user?->username,
                'target_type' => $this->targetType($like->likeable_type),
                'target_id' => $like->likeable_id,
                'excerpt' => null,
                'created_at' => $like->created_at,
            ]))
            ->merge($shares->map(fn (Share $share) => [
                'type' => 'share',
                'label' => 'shared',
                'actor' => $share->user?->username,
                'target_type' => 'post',
                'target_id' => $share->post_id,
                'excerpt' => null,
                'created_at' => $share->created_at,
            ]))
            ->sortByDesc('created_at')
            ->values()
            ->slice(0, $limit)
            ->map(fn (array $item) => [
                ...$item,
                'created_at' => Carbon::parse($item['created_at'])->toIso8601String(),
            ])
            ->all();

        return response()->json([
            'generated_at' => now()->toIso8601String(),
            'online' => $presence->online(),
            'registrations' => $registrations->map(fn (User $user) => [
                'id' => $user->id,
                'username' => $user->username,
                'name' => $user->name,
                'created_at' => $user->created_at->toIso8601String(),
            ])->values(),
            'posts' => $posts->map(fn (Post $post) => [
                'id' => $post->id,
                'username' => $post->user?->username,
                'excerpt' => Str::limit((string) $post->content, 200),
                'created_at' => $post->created_at->toIso8601String(),
            ])->values(),
            'comments' => $comments->map(fn (Comment $comment) => [
                'id' => $comment->id,
                'username' => $comment->user?->username,
                'post_id' => $comment->post_id,
                'excerpt' => Str::limit((string) $comment->body, 200),
                'created_at' => $comment->created_at->toIso8601String(),
            ])->values(),
            'likes' => $likes->map(fn (Like $like) => [
                'id' => $like->id,
                'username' => $like->user?->username,
                'target_type' => $this->targetType($like->likeable_type),
                'target_id' => $like->likeable_id,
                'created_at' => $like->created_at->toIso8601String(),
            ])->values(),
            'shares' => $shares->map(fn (Share $share) => [
                'id' => $share->id,
                'username' => $share->user?->username,
                'post_id' => $share->post_id,
                'created_at' => $share->created_at->toIso8601String(),
            ])->values(),
            'activity' => $activity,
        ]);
    }

    public function series(Request $request, TimeSeriesService $series): JsonResponse
    {
        $validated = $request->validate([
            'range' => ['required', 'string', Rule::in(['1h', '6h', '24h', '7d', '30d', '90d', 'custom'])],
            'metric' => ['required', 'string', Rule::in(TimeSeriesService::METRICS)],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        if ($validated['range'] === 'custom') {
            if (blank($validated['from'] ?? null) || blank($validated['to'] ?? null)) {
                throw ValidationException::withMessages([
                    'from' => 'from and to are required for a custom range.',
                ]);
            }

            if (Carbon::parse($validated['from'])->gte(Carbon::parse($validated['to']))) {
                throw ValidationException::withMessages([
                    'to' => 'from must be before to.',
                ]);
            }
        }

        return response()->json([
            'generated_at' => now()->toIso8601String(),
            'data' => $series->get(
                $validated['range'],
                $validated['metric'],
                $validated['from'] ?? null,
                $validated['to'] ?? null,
            ),
        ]);
    }

    private function targetType(string $type): string
    {
        return match (true) {
            str_ends_with($type, 'Post') => 'post',
            str_ends_with($type, 'Event') => 'event',
            default => 'comment',
        };
    }
}
