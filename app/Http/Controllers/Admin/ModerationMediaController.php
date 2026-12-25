<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PostMedium;
use App\Services\MediaService;
use Illuminate\Support\Facades\Storage;

/**
 * Owner-only media preview for the moderation console. Serves the private
 * media disk file through the admin host, so flagged/removed content can be
 * reviewed without exposing it on the user host (the public route 404s for it).
 */
class ModerationMediaController extends Controller
{
    public function show(PostMedium $medium)
    {
        $path = $medium->file_path ?: $medium->thumbnail_path;

        abort_unless(is_string($path) && $path !== '', 404);
        abort_unless(Storage::disk('media')->exists($path), 404);

        return Storage::disk('media')->response($path, basename($path), [
            'Content-Type' => app(MediaService::class)->mimeForPath($path),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }
}
