<?php

namespace Tests\Unit\Services;

use App\Services\AdMediaService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AdMediaServiceTest extends TestCase
{
    private string $mp4 = '';

    private string $webm = '';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');

        $this->mp4 = $this->makeVideo(2, 'libx264', 'mp4');
        $this->webm = $this->makeVideo(2, 'libvpx-vp9', 'webm');
    }

    protected function tearDown(): void
    {
        foreach ([$this->mp4, $this->webm] as $path) {
            if ($path !== '' && file_exists($path)) {
                @unlink($path);
            }
        }

        parent::tearDown();
    }

    public function test_banner_is_reencoded_to_webp_under_ads_with_uuid_name(): void
    {
        $meta = app(AdMediaService::class)->store(UploadedFile::fake()->image('banner.jpg', 800, 400));

        $this->assertMatchesRegularExpression(
            '#^ads/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.webp$#',
            $meta['path'],
        );
        $this->assertSame('image/webp', $meta['mime_type']);
        $this->assertSame(800, $meta['width']);
        $this->assertSame(400, $meta['height']);
        $this->assertNull($meta['duration_seconds']);
        $this->assertSame(Storage::disk('media')->size($meta['path']), $meta['file_size']);
        $this->assertTrue(Storage::disk('media')->exists($meta['path']));
    }

    public function test_banner_payload_appended_to_image_bytes_is_stripped(): void
    {
        $file = UploadedFile::fake()->image('banner.jpg', 640, 360);
        $real = $file->getRealPath();
        $this->assertNotFalse($real);

        file_put_contents($real, file_get_contents($real).'<?php echo "pwned"; ?>');

        $meta = app(AdMediaService::class)->store(new UploadedFile($real, 'banner.jpg', null, null, true));

        $stored = Storage::disk('media')->get($meta['path']);
        $this->assertIsString($stored);
        $this->assertStringNotContainsString('<?php', $stored);
    }

    public function test_mp4_video_is_stored_with_duration(): void
    {
        $meta = app(AdMediaService::class)->store(new UploadedFile($this->mp4, 'ad.mp4', null, null, true));

        $this->assertStringEndsWith('.mp4', $meta['path']);
        $this->assertSame('video/mp4', $meta['mime_type']);
        $this->assertSame(2, $meta['duration_seconds']);
        $this->assertNull($meta['width']);
        $this->assertNull($meta['height']);
        $this->assertSame(Storage::disk('media')->size($meta['path']), $meta['file_size']);
    }

    public function test_webm_video_is_stored_with_duration(): void
    {
        $meta = app(AdMediaService::class)->store(new UploadedFile($this->webm, 'ad.webm', null, null, true));

        $this->assertStringEndsWith('.webm', $meta['path']);
        $this->assertSame('video/webm', $meta['mime_type']);
        $this->assertSame(2, $meta['duration_seconds']);
    }

    public function test_svg_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        app(AdMediaService::class)->store(UploadedFile::fake()->create('ad.svg', 10, 'image/svg+xml'));
    }

    public function test_php_file_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        app(AdMediaService::class)->store(UploadedFile::fake()->create('ad.php', 10, 'application/x-php'));
    }

    public function test_oversized_banner_is_rejected(): void
    {
        config(['admin.ads.banner_max_bytes' => 1024]);

        $this->expectException(ValidationException::class);

        app(AdMediaService::class)->store(UploadedFile::fake()->image('big.jpg', 1000, 1000)->size(6000));
    }

    public function test_oversized_video_is_rejected(): void
    {
        config(['admin.ads.video_max_bytes' => 1024]);

        $this->expectException(ValidationException::class);

        app(AdMediaService::class)->store(UploadedFile::fake()->create('ad.mp4', 6000, 'video/mp4'));
    }

    public function test_video_over_duration_is_rejected(): void
    {
        config(['admin.ads.video_max_seconds' => 1]);

        $this->expectException(ValidationException::class);

        app(AdMediaService::class)->store(new UploadedFile($this->mp4, 'ad.mp4', null, null, true));
    }

    public function test_video_with_disallowed_codec_is_rejected(): void
    {
        config(['admin.ads.allowed_video_codecs' => ['vp9']]);

        $this->expectException(ValidationException::class);

        app(AdMediaService::class)->store(new UploadedFile($this->mp4, 'ad.mp4', null, null, true));
    }

    public function test_storage_quota_is_enforced(): void
    {
        config(['admin.ads.total_quota_bytes' => 100]);

        $this->expectException(ValidationException::class);

        app(AdMediaService::class)->store(UploadedFile::fake()->image('banner.jpg', 800, 400));
    }

    public function test_client_filename_and_extension_are_ignored(): void
    {
        $meta = app(AdMediaService::class)->store(UploadedFile::fake()->image('payload.php', 320, 240));

        $this->assertStringEndsWith('.webp', $meta['path']);
        $this->assertStringNotContainsString('php', basename($meta['path']));
    }

    public function test_delete_only_removes_ads_files(): void
    {
        $meta = app(AdMediaService::class)->store(UploadedFile::fake()->image('banner.jpg', 320, 240));
        Storage::disk('media')->put('posts/keep.jpg', 'keep');

        app(AdMediaService::class)->delete($meta['path']);
        $this->assertFalse(Storage::disk('media')->exists($meta['path']));

        app(AdMediaService::class)->delete('../posts/keep.jpg');
        $this->assertTrue(Storage::disk('media')->exists('posts/keep.jpg'));
    }

    private function makeVideo(int $seconds, string $codec, string $extension): string
    {
        $path = tempnam(sys_get_temp_dir(), 'ad_media_').'.'.$extension;

        $args = [
            'ffmpeg', '-y', '-f', 'lavfi',
            '-i', "testsrc=size=320x240:rate=10:duration={$seconds}",
            '-c:v', $codec,
        ];

        if ($extension === 'mp4') {
            $args[] = '-pix_fmt';
            $args[] = 'yuv420p';
            $args[] = '-movflags';
            $args[] = '+faststart';
        } else {
            $args[] = '-b:v';
            $args[] = '1M';
        }

        $args[] = $path;

        $process = Process::run($args);

        if (! $process->successful()) {
            $this->markTestSkipped('ffmpeg could not generate a test video: '.$process->errorOutput());
        }

        return $path;
    }
}