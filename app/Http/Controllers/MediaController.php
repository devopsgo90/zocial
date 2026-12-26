<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\Post;
use App\Models\PostMedium;
use App\Models\User;
use App\Services\MediaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MediaController extends Controller
{
    public function __construct(private readonly MediaService $media) {}

    /**
     * Stream a private media file. Authentication is not assumed: the route
     * serves public media to guests, so $user may be null.
     *
     * TASK-223 fixes the F2 authorization hole: the original query built
     * `file_path = ? OR thumbnail_path = ? AND EXISTS visible post`, so the
     * visibility check only applied to thumbnails. Every path — original,
     * thumbnail or width variant — now resolves to its PostMedium row and is
     * gated on the post being visible to the caller AND published (or the
     * caller being the author, who needs review access to their own media).
     */
    public function show(Request $request, string $path): StreamedResponse
    {
        $path = ltrim($path, '/');

        abort_unless($this->media->isServable($path), 404);
        abort_unless(Storage::disk('media')->exists($path), 404);

        $user = $request->user();

        if (str_starts_with($path, 'posts/')) {
            $medium = $this->mediumFor($path);
            abort_if($medium === null, 404);

            // The Post global scope hides flagged/removed posts from non-authors;
            // load it unfiltered so the gate below can return a clean 404 instead
            // of a null-property 500 (TASK-223).
            $post = Post::withoutGlobalScope(Post::GLOBAL_SCOPE)->find($medium->post_id);
            abort_if($post === null, 404);

            $isAuthor = $user !== null && $post->user_id === $user->id;

            // Fail closed: only approved posts are public; authors can always
            // fetch their own pending media while it is under review.
            abort_unless($isAuthor || $post->moderation_status === Post::MODERATION_APPROVED, 404);
            abort_unless($post->isVisibleTo($user), 404);
        } elseif (str_starts_with($path, 'avatars/') || str_starts_with($path, 'covers/')) {
            // Regression fix (2026-12-26): the TASK-223 rewrite dropped the
            // profile-art pass-through, so every avatar/cover URL — all of
            // them built with route('media.show', path) — fell into the
            // final abort(404) and profile pictures looked broken. Same
            // reference-based gate as group art: the file serves only while
            // some existing user's avatar_path/cover_photo_path points at
            // it, so replaced or account-deleted images stop resolving.
            $isProfileArt = User::query()
                ->where('avatar_path', $path)
                ->orWhere('cover_photo_path', $path)
                ->exists();

            abort_unless($isProfileArt, 404);
        } elseif (str_starts_with($path, 'groups/')) {
            // Group covers/avatars are not post media. Their availability
            // follows the existing rule (artwork attached to a group), while
            // group membership is enforced by the group page itself.
            $isGroupArt = Group::query()
                ->where('cover_photo_path', $path)
                ->orWhere('avatar_path', $path)
                ->exists();

            abort_unless($isGroupArt, 404);
        } else {
            abort(404);
        }

        $disk = Storage::disk('media');
        $mime = app(MediaService::class)->mimeForPath($path); // deterministic, path-derived

        return $disk->response($path, basename($path), [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }

    /**
     * Resolve any stored media path (original, thumbnail or variant) to its
     * PostMedium row. Variants live in a JSON map, so they are matched with
     * a JSON containment test rather than a string LIKE.
     */
    private function mediumFor(string $path): ?PostMedium
    {
        return PostMedium::query()
            ->where(function ($q) use ($path) {
                $q->where('file_path', $path)->orWhere('thumbnail_path', $path);
            })
            ->orWhereJsonContains('variants', $path)
            ->first();
    }
}
