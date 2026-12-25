<?php

namespace App\Services;

use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * TASK-143: trending = engagement velocity in the last 24 h
 * (1×likes + 2×comments + 3×shares on posts published within 48 h).
 * Only globally-visible timeline posts qualify, so the ranked id list is
 * cacheable under the shared zocial:trending:24h key (300 s, ADR).
 */
class TrendingService
{
    private const WINDOW_ENGAGEMENT = 86400;  // last 24 h of activity

    private const WINDOW_AGE = 172800;        // posts younger than 48 h

    /** @return array<int, array{post_id: int, score: int}> */
    public function ranked(): array
    {
        return Cache::remember('zocial:trending:24h', 300, function () {
            $engSince = now()->subSeconds(self::WINDOW_ENGAGEMENT);
            $ageSince = now()->subSeconds(self::WINDOW_AGE);

            $likes = DB::table('likes')->where('likeable_type', Post::class)
                ->where('created_at', '>=', $engSince)
                ->select('likeable_id as post_id', DB::raw('count(*) as c'))
                ->groupBy('likeable_id');

            $comments = DB::table('comments')->where('created_at', '>=', $engSince)
                ->select('post_id', DB::raw('count(*) as c'))
                ->groupBy('post_id');

            $shares = DB::table('shares')->where('created_at', '>=', $engSince)
                ->select('post_id', DB::raw('count(*) as c'))
                ->groupBy('post_id');

            // merge three grouped counts in PHP: volumes are small (24 h window)
            $scores = [];
            foreach ([$likes->get(), $comments->get(), $shares->get()] as $i => $set) {
                $weight = [1, 2, 3][$i];
                foreach ($set as $row) {
                    $pid = (int) $row->post_id;
                    $scores[$pid] = ($scores[$pid] ?? 0) + $weight * (int) $row->c;
                }
            }

            if ($scores === []) {
                return [];
            }

            $eligible = Post::query()
                ->whereNull('group_id')
                ->where('visibility', Post::VISIBILITY_PUBLIC)
                ->where('created_at', '>=', $ageSince)
                ->whereIn('id', array_keys($scores))
                ->pluck('id')
                ->all();

            $ranked = array_values(array_filter(array_map(
                fn (int $id) => in_array($id, $eligible, true) ? ['post_id' => $id, 'score' => $scores[$id]] : null,
                array_keys($scores),
            )));

            usort($ranked, fn (array $a, array $b) => $b['score'] <=> $a['score'] ?: $b['post_id'] <=> $a['post_id']);

            return array_slice($ranked, 0, 50);
        });
    }

    /**
     * @return array<int, Post> hydrated posts in trend order (max $limit)
     */
    public function posts(?User $me, int $limit = 5): array
    {
        $ranked = $this->ranked();
        if ($ranked === []) {
            return [];
        }

        $ids = array_column($ranked, 'post_id');
        $posts = Post::query()
            ->with(['user', 'media', 'group:id,name,slug', 'sharedPost.user'])
            ->whereIn('id', $ids)
            ->visibleTo($me)
            ->get()
            ->keyBy('id');

        $out = [];
        foreach ($ranked as $row) {
            if ($p = $posts->get($row['post_id'])) {
                $out[] = $p;
            }
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }
}
