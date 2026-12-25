<?php

namespace App\Services\Moderation;

use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Extracts frames from a video with ffmpeg: one frame per interval (default
 * 3 s), capped (default 12), into a private temp directory. The caller owns
 * cleanup; unreadable or frame-less media throws so the job flags it.
 */
final class VideoFrameSampler
{
    private const FFMPEG_FALLBACK = '/usr/bin/ffmpeg';

    public function __construct(private readonly string $ffmpeg) {}

    public static function make(): self
    {
        // Process::path() returns a PendingProcess, not a string — resolve the
        // binary with the shell and fall back to the distro path.
        $resolved = @shell_exec('command -v ffmpeg');
        $path = trim((string) $resolved);

        return new self($path !== '' ? $path : self::FFMPEG_FALLBACK);
    }

    /**
     * @return list<string> absolute frame paths, oldest first
     */
    public function frames(string $videoPath, int $interval, int $maxFrames): array
    {
        if (! is_executable($this->ffmpeg)) {
            throw new RuntimeException('ffmpeg is not executable.');
        }

        if (! is_file($videoPath) || ! is_readable($videoPath)) {
            throw new RuntimeException('Video file is missing or unreadable.');
        }

        $dir = sys_get_temp_dir().'/zocial-frames/'.Str::uuid();
        if (! mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new RuntimeException('Cannot create scratch directory for frame extraction.');
        }

        $pattern = $dir.'/frame-%04d.jpg';

        try {
            $process = Process::run([
                $this->ffmpeg,
                '-nostdin',
                '-y',
                '-i',
                $videoPath,
                '-vf',
                'fps=1/'.$interval,
                '-frames:v',
                (string) $maxFrames,
                $pattern,
            ]);

            if ($process->failed()) {
                throw new RuntimeException('ffmpeg frame extraction failed.');
            }

            $frames = glob($dir.'/frame-*.jpg') ?: [];
            sort($frames);

            if ($frames === []) {
                throw new RuntimeException('Video produced no frames.');
            }

            return $frames;
        } catch (\Throwable $e) {
            $this->removeDirectory($dir);
            throw $e;
        }
    }

    /** @param list<string> $frames */
    public function cleanup(array $frames): void
    {
        $directory = $frames === [] ? null : dirname($frames[0]);

        if ($directory !== null) {
            $this->removeDirectory($directory);
        }
    }

    private function removeDirectory(string $dir): void
    {
        foreach (glob($dir.'/*') ?: [] as $file) {
            @unlink($file);
        }

        @rmdir($dir);
    }
}
