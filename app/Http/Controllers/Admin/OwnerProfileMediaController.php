<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\MediaService;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Owner-portal profile-art stream (avatars/covers).
 *
 * The public /media/{path} route lives behind the web auth guard, so an
 * owner session on the admin host could never load user photos from it —
 * every avatar in the portal rendered broken (owner report 2026-12-26).
 * This route serves the same bytes under the admin auth stack instead.
 *
 * Gate mirrors MediaController's profile-art rule: the file streams only
 * while some existing user still references it (replaced uploads and
 * deleted-account art 404), and the route pattern restricts paths to the
 * avatars//covers prefixes, so post media and group art never leak here.
 */
class OwnerProfileMediaController extends Controller
{
    public function show(string $path, MediaService $media): StreamedResponse
    {
        $referenced = User::query()
            ->where('avatar_path', $path)
            ->orWhere('cover_photo_path', $path)
            ->exists();

        abort_unless($referenced, 404);

        $disk = Storage::disk('media');

        abort_unless($disk->exists($path), 404);

        return $disk->response($path, basename($path), [
            'Content-Type' => $media->mimeForPath($path),
            'Cache-Control' => 'private, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }
}
