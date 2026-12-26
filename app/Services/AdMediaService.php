<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;

/**
 * Advertisement media pipeline (plan B.6).
 *
 * - Banner: finfo content sniff (JPEG/PNG/WebP), decode, re-encode to WebP
 *   (strips appended payloads) and store on the private media disk under
 *   ads/ with a UUID name and an extension derived from the detected MIME.
 * - Video: finfo (MP4/WebM), ffprobe must report a video stream with an
 *   allowed codec and a duration within the configured maximum; the original
 *   bytes are stored under ads/ with a UUID name.
 * - Per-file size limits and the total ad storage quota come from
 *   config('admin.ads'), so the owner settings page can adjust them later.
 * - Fail closed: unsupported, corrupt, oversized, over-duration or
 *   over-quota uploads raise a validation error and store nothing.
 */
class AdMediaService
{
    private const IMAGE_EXT = [
        'image/jpeg' => 'webp',
        'image/png' => 'webp',
        'image/webp' => 'webp',
    ];

    private const VIDEO_EXT = [
        'video/mp4' => 'mp4',
        'video/webm' => 'webm',
    ];

    private const ROOT = 'ads';

    /**
     * @return array{path:string,mime_type:string,file_size:int,width:?int,height:?int,duration_seconds:?int}
     */
    public function store(UploadedFile $file): array
    {
        $real = $file->getRealPath();

        if ($real === false || ! is_file($real)) {
            throw $this->error('The media file could not be read.');
        }

        $size = $file->getSize();
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($real) ?: '';

        if (in_array($mime, (array) AdminRuntimeSettings::ad('allowed_image_mimes', array_keys(self::IMAGE_EXT)), true)) {
            return $this->storeImage($real, $mime, $size);
        }

        if (in_array($mime, (array) AdminRuntimeSettings::ad('allowed_video_mimes', array_keys(self::VIDEO_EXT)), true)) {
            return $this->storeVideo($real, $mime, $size);
        }

        throw $this->error('Unsupported media type. Only JPEG, PNG, WebP and MP4/WebM videos are allowed.');
    }

    /** @return array{path:string,mime_type:string,file_size:int,width:int,height:int,duration_seconds:null} */
    private function storeImage(string $real, string $mime, int $size): array
    {
        $max = (int) AdminRuntimeSettings::ad('banner_max_bytes', 5 * 1024 * 1024);

        if ($size > $max) {
            throw $this->error('Banner images may not exceed the configured size limit.');
        }

        try {
            $image = (new ImageManager(new Driver))->decode($real);
            $encoded = (string) $image->encodeUsingFileExtension('webp', quality: 80);
        } catch (\Throwable) {
            throw $this->error('The image could not be decoded. It may be corrupt or unsupported.');
        }

        $path = $this->path(self::IMAGE_EXT[$mime]);
        $this->ensureCapacity(strlen($encoded));

        Storage::disk('media')->put($path, $encoded);

        return [
            'path' => $path,
            'mime_type' => 'image/webp',
            'file_size' => strlen($encoded),
            'width' => $image->width(),
            'height' => $image->height(),
            'duration_seconds' => null,
        ];
    }

    /** @return array{path:string,mime_type:string,file_size:int,width:null,height:null,duration_seconds:int} */
    private function storeVideo(string $real, string $mime, int $size): array
    {
        $max = (int) AdminRuntimeSettings::ad('video_max_bytes', 50 * 1024 * 1024);

        if ($size > $max) {
            throw $this->error('Video files may not exceed the configured size limit.');
        }

        $probe = $this->probe($real);

        $path = $this->path(self::VIDEO_EXT[$mime]);
        $this->ensureCapacity($size);

        Storage::disk('media')->put($path, file_get_contents($real));

        return [
            'path' => $path,
            'mime_type' => $mime,
            'file_size' => $size,
            'width' => null,
            'height' => null,
            'duration_seconds' => (int) round($probe['duration']),
        ];
    }

    /**
     * @return array{codec:string,duration:float}
     */
    private function probe(string $path): array
    {
        $ffprobe = trim((string) (@shell_exec('command -v ffprobe') ?: '')) ?: '/usr/bin/ffprobe';

        if (! is_executable($ffprobe)) {
            throw $this->error('Video probing is unavailable (ffprobe not found).');
        }

        $process = Process::run([
            $ffprobe, '-v', 'error', '-select_streams', 'v:0',
            '-show_entries', 'stream=codec_name,width,height,duration',
            '-show_entries', 'format=duration',
            '-of', 'json', $path,
        ]);

        if (! $process->successful()) {
            throw $this->error('The video could not be probed. It may be corrupt or unsupported.');
        }

        $data = json_decode($process->output(), true);
        $stream = $data['streams'][0] ?? null;

        if (! is_array($stream) || empty($stream['codec_name'])) {
            throw $this->error('The video does not contain a video stream.');
        }

        $codec = (string) $stream['codec_name'];
        $allowed = (array) AdminRuntimeSettings::ad('allowed_video_codecs', ['h264', 'hevc', 'vp9', 'vp8', 'av1']);

        if (! in_array($codec, $allowed, true)) {
            throw $this->error("The video codec {$codec} is not allowed.");
        }

        $duration = (float) ($data['format']['duration'] ?? $stream['duration'] ?? 0);

        if ($duration <= 0) {
            throw $this->error('The video duration could not be determined.');
        }

        $maxSeconds = (int) AdminRuntimeSettings::ad('video_max_seconds', 60);

        if ($duration > $maxSeconds) {
            throw $this->error('Videos may not exceed the configured duration limit.');
        }

        return ['codec' => $codec, 'duration' => $duration];
    }

    private function ensureCapacity(int $bytes): void
    {
        $quota = (int) AdminRuntimeSettings::ad('total_quota_bytes', 5 * 1024 * 1024 * 1024);
        $disk = Storage::disk('media');
        $used = 0;

        foreach ($disk->allFiles(self::ROOT) as $file) {
            $used += (int) $disk->size($file);
        }

        if ($used + $bytes > $quota) {
            throw $this->error('The advertisement storage quota has been reached.');
        }
    }

    private function path(string $extension): string
    {
        return self::ROOT.'/'.Str::uuid().'.'.$extension;
    }

    private function error(string $message): ValidationException
    {
        return ValidationException::withMessages(['media' => $message]);
    }

    public function delete(?string $path): void
    {
        if (! $path || ! str_starts_with($path, self::ROOT.'/') || str_contains($path, '..')) {
            return;
        }

        Storage::disk('media')->delete($path);
    }
}