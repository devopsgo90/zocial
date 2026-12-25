<?php

namespace App\Jobs;

use App\Models\PostMedium;
use App\Services\MediaService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

/**
 * Generates photo thumbnails (150/600/1200) and extracts a video preview
 * frame (ffmpeg) for one post_media row. Runs on the queue.
 */
class GenerateMediaVariants implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $postMediumId)
    {
    }

    public function handle(MediaService $media): void
    {
        $item = PostMedium::find($this->postMediumId);

        if (! $item) {
            return;
        }

        if ($item->file_type === 'photo') {
            // TASK-157: width variants (WebP q80) for srcset + 150px blur placeholder.
            $variants = [];

            foreach ([1200, 600, 150] as $size) {
                $thumb = $media->variantFrom($item->file_path, $size);

                if ($thumb) {
                    $variants[(string) $size] = $thumb;
                }
            }

            $update = ['variants' => $variants ?: null];

            if ($card = ($variants['600'] ?? $variants['1200'] ?? null)) {
                $update['thumbnail_path'] = $card;
            }

            $item->forceFill($update)->saveQuietly();
        } elseif ($item->file_type === 'video') {
            $thumb = $media->videoPoster($item->file_path);

            if ($thumb) {
                $item->forceFill(['thumbnail_path' => $thumb])->saveQuietly();
            }
        }
    }
}
