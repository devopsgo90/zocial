<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\PostMedium;
use App\Services\MediaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MediaController extends Controller
{
    public function __construct(private readonly MediaService $media) {}

    /**
     * Stream a private media file. Authentication required; visibility rules
     * per file type are enforced here (post/group media checks DB access).
     */
    public function show(Request $request, string $path): StreamedResponse
    {
        $path = ltrim($path, '/');

        abort_unless($this->media->isServable($path), 404);
        abort_unless(Storage::disk('media')->exists($path), 404);

        // Posts media: only viewers allowed to see the post can see its files.
        if (str_starts_with($path, 'posts/') || str_starts_with($path, 'groups/')) {
            $ownedByVisiblePost = PostMedium::query()
                ->where('file_path', $path)
                ->orWhere('thumbnail_path', $path)
                ->whereHas('post', fn ($q) => $q->visibleTo($request->user()))
                ->exists();

            $isGroupCover = str_starts_with($path, 'groups/')
                && Group::where('cover_photo_path', $path)->orWhere('avatar_path', $path)->exists();

            abort_unless($ownedByVisiblePost || $isGroupCover, 404);
        }

        $disk = Storage::disk('media');
        $mime = app(MediaService::class)->mimeForPath($path); // TASK-150/157: deterministic, path-derived

        return $disk->response($path, basename($path), [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }
}
