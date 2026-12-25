<?php

namespace App\Services;

use App\Jobs\GenerateMediaVariants;
use App\Models\Post;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Phase 10 refactor: post persistence (row + media attach + variant jobs)
 * shared by the timeline composer and group composers (TASK-139).
 */
class PostService
{
    public function __construct(
        private readonly MediaService $media,
        private readonly ModerationService $moderation,
    ) {}

    /**
     * @param  array{content?: ?string, visibility: string, group_id?: ?int, user_id: int}  $attributes
     * @param  array<int, UploadedFile>  $photos
     */
    public function create(array $attributes, array $photos = [], ?UploadedFile $video = null): Post
    {
        $type = $video ? 'video' : (count($photos) > 0 ? 'photo' : 'text');

        $post = DB::transaction(function () use ($attributes, $type) {
            return Post::create([
                'user_id' => $attributes['user_id'],
                'group_id' => $attributes['group_id'] ?? null,
                'type' => $type,
                'content' => $attributes['content'] ?? null,
                'visibility' => $attributes['visibility'],
            ]);
        });

        foreach ($photos as $i => $photo) {
            $path = $this->media->storeImage($photo, 'posts/photos', 1600);
            $medium = $post->media()->create([
                'file_path' => $path,
                'file_type' => 'photo',
                'mime_type' => $this->media->mimeForPath($path),
                'file_size' => $photo->getSize(),
                'sort_order' => $i,
            ]);
            GenerateMediaVariants::dispatch($medium->id);
        }

        if ($video) {
            $path = $this->media->storeVideo($video, 'posts/videos');
            $medium = $post->media()->create([
                'file_path' => $path,
                'file_type' => 'video',
                'mime_type' => $this->media->mimeForPath($path),
                'file_size' => $video->getSize(),
            ]);
            GenerateMediaVariants::dispatch($medium->id);
        }

        StatsCache::forget($attributes['user_id']); // TASK-155

        // TASK-229: text-only posts are decided in-request; media posts go to
        // the queue and stay pending until the worker finishes.
        $this->moderation->submit($post);

        return $post;
    }
}
