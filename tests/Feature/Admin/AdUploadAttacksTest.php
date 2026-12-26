<?php

namespace Tests\Feature\Admin;

use App\Models\AdminSetting;
use App\Models\Advertisement;
use App\Services\AdminRuntimeSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * TASK-259 — adversarial uploads against the real admin endpoint.
 *
 * Two enforcement layers must both hold: the FormRequest mimes/size gate
 * (client-facing) and AdMediaService's content sniff + decode/re-encode +
 * ffprobe (authoritative). Every case is asserted with "no advertisement
 * row exists afterwards" — an attacker cannot even get a rejected file
 * persisted. Surviving stores are checked for UUID naming, webp re-encode
 * payload stripping and non-executable streamed content types.
 */
class AdUploadAttacksTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
        config(['session.driver' => 'file']);

        $this->artisan('zocial:owner:provision', [
            '--email' => 'owner@example.com',
            '--name' => 'Portal Owner',
            '--password' => 'correct-horse-battery',
            '--without-2fa' => true,
        ])->assertExitCode(0);

        $this->call('POST', 'http://'.config('admin.domain').'/login', [
            'email' => 'owner@example.com',
            'password' => 'correct-horse-battery',
        ])->assertRedirect('/dashboard');
    }

    private function upload(UploadedFile $file, array $overrides = []): TestResponse
    {
        return $this->call('POST', 'http://'.config('admin.domain').'/ads', array_merge([
            'title' => 'Attack probe',
            'format' => 'banner',
            'placement' => 'sidebar_banner',
            'destination_url' => 'https://partner.example/x',
            'starts_at' => now()->subHour()->format('Y-m-d\TH:i'),
            'ends_at' => now()->addHour()->format('Y-m-d\TH:i'),
            'is_active' => '1',
        ], $overrides, ['media' => $file]));
    }

    public function test_php_script_disguised_as_jpeg_is_rejected(): void
    {
        $res = $this->upload(UploadedFile::fake()->createWithContent('shell.jpg', "<?php system(\$_GET['c']); ?>"));

        // Passes the .jpg extension gate, dies at content sniffing.
        $this->assertSame(0, Advertisement::withoutGlobalScopes()->count());
        $res->assertSessionHasErrors('media');
    }

    public function test_php_script_disguised_as_mp4_is_rejected(): void
    {
        $res = $this->upload(UploadedFile::fake()->createWithContent('shell.mp4', "<?php echo 'pwned';"), ['format' => 'video']);

        $this->assertSame(0, Advertisement::count());
        $res->assertSessionHasErrors('media');
    }

    public function test_gif_php_polyglot_is_rejected_at_the_mimes_gate(): void
    {
        $gif = 'GIF89a'.pack('v', 1).pack('v', 1)."\x00\x00\x00<?php phpinfo(); ?>";
        $res = $this->upload(UploadedFile::fake()->createWithContent('animation.gif', $gif));

        $this->assertSame(0, Advertisement::count());
        $res->assertSessionHas('errors');
    }

    public function test_png_php_polyglot_is_rejected_by_strict_decode(): void
    {
        // Real PNG header + appended PHP: even though the sniff sees
        // image/png, the strict GD decode refuses trailing bytes and nothing
        // is persisted. (If a future decoder ever becomes lenient, the
        // re-encode path below still guarantees the stored bytes are webp
        // without the trailer.)
        $tmp = tempnam(sys_get_temp_dir(), 'poly');
        $im = imagecreatetruecolor(64, 64);
        imagefill($im, 0, 0, imagecolorallocate($im, 10, 20, 30));
        imagepng($im, $tmp);
        imagedestroy($im);
        file_put_contents($tmp, "<?php system(\$_GET['c']); ?>", FILE_APPEND);

        $file = new UploadedFile($tmp, 'payload.png', 'image/png', null, true);

        $res = $this->upload($file);

        $this->assertSame(0, Advertisement::count(), 'polyglot must never be stored');
        $res->assertSessionHasErrors('media');
        $this->assertSame([], array_values(array_filter(
            Storage::disk('media')->allFiles(),
            fn (string $f): bool => str_contains($f, 'payload') || str_ends_with($f, '.php') || str_contains($f, '.png'),
        )));

        // Control: the same dimensions without a trailer DO store, always
        // re-encoded to webp — proving the rejection is content-driven.
        $this->upload(UploadedFile::fake()->image('clean2.png', 64, 64))->assertRedirect();
        $ad = Advertisement::firstOrFail();
        $stored = Storage::disk('media')->get($ad->media_path);
        $this->assertStringStartsWith('RIFF', substr($stored, 0, 4));
        $this->assertStringNotContainsString('<?php', $stored);
        $this->assertSame('image/webp', $ad->mime_type);

        // …and the stream route serves it only as webp + nosniff.
        $this->admin('GET', "/ads/{$ad->id}/media")
            ->assertOk()->assertHeader('Content-Type', 'image/webp')->assertHeader('X-Content-Type-Options', 'nosniff');

        @unlink($tmp);
    }

    public function test_svg_is_rejected_even_with_spoofed_extension(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(1)</script></svg>';

        $res = $this->upload(UploadedFile::fake()->createWithContent('vector.webp', $svg));

        $this->assertSame(0, Advertisement::count());
        $res->assertSessionHasErrors('media');
    }

    public function test_php_named_php_is_rejected_by_extension(): void
    {
        // Bypasses the form (media rule lists allowed extensions) — assert a
        // .php filename never reaches storage regardless.
        $res = $this->call('POST', 'http://'.config('admin.domain').'/ads', [
            'title' => 'Ext probe',
            'format' => 'banner',
            'placement' => 'sidebar_banner',
            'destination_url' => 'https://partner.example/x',
            'starts_at' => now()->subHour()->format('Y-m-d\TH:i'),
            'ends_at' => now()->addHour()->format('Y-m-d\TH:i'),
            'is_active' => '1',
            'media' => UploadedFile::fake()->createWithContent('evil.php', '<?= 1 ?>'),
        ]);

        $this->assertSame(0, Advertisement::count());
        $res->assertSessionHas('errors');
        Storage::disk('media')->assertMissing('ads/evil.php');
    }

    public function test_oversized_image_is_rejected_at_the_runtime_limit(): void
    {
        AdminSetting::put(AdminRuntimeSettings::KEY_ADS, ['banner_max_bytes' => 10_240]);

        $res = $this->upload(UploadedFile::fake()->image('huge.png', 2400, 2400));

        $this->assertSame(0, Advertisement::count());
        $res->assertSessionHasErrors('media');
    }

    public function test_overlong_video_is_rejected_by_probe(): void
    {
        if (! is_executable('/usr/bin/ffprobe') && ! trim((string) shell_exec('command -v ffprobe'))) {
            $this->markTestSkipped('ffprobe not installed on this box');
        }

        AdminSetting::put(AdminRuntimeSettings::KEY_ADS, ['video_max_seconds' => 1]);

        $tmp = (string) tempnam(sys_get_temp_dir(), 'vid').'.mp4';
        exec('ffmpeg -v error -f lavfi -i testsrc=duration=3:size=128x96:rate=10 -y '.escapeshellarg($tmp).' 2>/dev/null');
        $this->assertFileExists($tmp, 'ffmpeg fixture failed');

        $file = new UploadedFile($tmp, 'long.mp4', 'video/mp4', null, true);

        $res = $this->upload($file, ['format' => 'video']);

        $this->assertSame(0, Advertisement::count());
        $res->assertSessionHasErrors('media');

        @unlink($tmp);
    }

    public function test_path_traversal_filenames_are_never_used_for_storage(): void
    {
        $this->upload(UploadedFile::fake()->image('../../../../etc/passwd.png', 40, 40))
            ->assertRedirect();

        $ad = Advertisement::firstOrFail();

        $this->assertMatchesRegularExpression('#^ads/[0-9a-f-]{36}\.webp$#', $ad->media_path);

        // A crafted media_path (as if an attacker could edit the row) still
        // cannot escape the disk root through the stream route.
        $ad->forceFill(['media_path' => '../../../storage/logs/laravel.log'])->save();
        $this->admin('GET', "/ads/{$ad->id}/media")->assertNotFound();
    }

    public function test_executable_content_type_is_never_emitted_for_stored_ads(): void
    {
        $this->upload(UploadedFile::fake()->image('clean.png', 80, 60))->assertRedirect();
        $ad = Advertisement::firstOrFail();

        $res = $this->admin('GET', "/ads/{$ad->id}/media")->assertOk();

        $this->assertStringStartsWith('image/', (string) $res->headers->get('Content-Type'));
        $this->assertSame('nosniff', $res->headers->get('X-Content-Type-Options'));
    }

    public function test_user_site_guest_is_redirected_from_ad_media(): void
    {
        $this->upload(UploadedFile::fake()->image('clean3.png', 60, 40))->assertRedirect();
        $ad = Advertisement::firstOrFail();

        // The admin requests above left Authenticate's shouldUse('owner') on
        // the persistent test container (production gets a fresh container
        // per HTTP request, so this is harness-only). Reset to the app's
        // real default before probing the user host as a guest.
        Auth::shouldUse('web');
        $this->get(rtrim((string) config('app.url'), '/').'/ads/'.$ad->id.'/media')
            ->assertRedirect(); // auth middleware on the user host
    }

    private function admin(string $method, string $path, array $data = []): TestResponse
    {
        return $this->call($method, 'http://'.config('admin.domain').$path, $data);
    }
}
