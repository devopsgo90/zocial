<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Regression (2026-12-26): since the TASK-223 media rewrite, avatars/ and
 * covers/ paths fell through MediaController::show() to abort(404) — every
 * profile picture the app links (all built with route('media.show', path))
 * looked broken even though the upload itself succeeded. The full user flow
 * must work: upload via profile update, then fetch the stored path — as the
 * author, as another user, and as a guest. Replaced files must 404.
 */
class ProfileAvatarMediaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
    }

    private function verifiedUser(array $attrs = []): User
    {
        return User::factory()->create(array_merge(['email_verified_at' => now()], $attrs));
    }

    public function test_avatar_upload_via_profile_update_is_streamable_afterwards(): void
    {
        $me = $this->verifiedUser(['name' => 'Avatar Tester']);

        $this->actingAs($me)->patch('/settings/profile', [
            'name' => $me->name,
            'username' => $me->username,
            'avatar' => UploadedFile::fake()->image('me.jpg', 600, 600),
        ])->assertRedirect(route('profile.show', $me));

        $me->refresh();
        $this->assertNotNull($me->avatar_path);
        $this->assertStringStartsWith('avatars/', $me->avatar_path);
        Storage::disk('media')->assertExists($me->avatar_path);

        // The URL every component actually renders.
        $url = route('media.show', $me->avatar_path);

        $this->actingAs($me)->get($url)->assertOk()->assertHeader('Content-Type', Storage::disk('media')->mimeType($me->avatar_path));
        $this->actingAs($this->verifiedUser())->get($url)->assertOk();
        $this->get($url)->assertOk(); // guests receive avatars (public profile art)
    }

    public function test_cover_upload_is_streamable(): void
    {
        $me = $this->verifiedUser();

        $this->actingAs($me)->patch('/settings/profile', [
            'name' => $me->name,
            'username' => $me->username,
            'cover_photo' => UploadedFile::fake()->image('cover.jpg', 1600, 500),
        ])->assertRedirect();

        $me->refresh();
        $this->assertStringStartsWith('covers/', $me->cover_photo_path);

        $this->actingAs($this->verifiedUser())
            ->get(route('media.show', $me->cover_photo_path))
            ->assertOk();
    }

    public function test_replaced_avatar_no_longer_resolves(): void
    {
        $me = $this->verifiedUser();

        $this->actingAs($me)->patch('/settings/profile', [
            'name' => $me->name,
            'username' => $me->username,
            'avatar' => UploadedFile::fake()->image('first.jpg', 400, 400),
        ])->assertRedirect();
        $first = $me->fresh()->avatar_path;

        $this->actingAs($me)->patch('/settings/profile', [
            'name' => $me->name,
            'username' => $me->username,
            'avatar' => UploadedFile::fake()->image('second.jpg', 400, 400),
        ])->assertRedirect();
        $second = $me->fresh()->avatar_path;

        $this->actingAs($me)->get(route('media.show', $second))->assertOk();
        $this->actingAs($me)->get(route('media.show', $first))->assertNotFound();
    }

    public function test_unknown_avatar_path_and_traversal_still_404(): void
    {
        $me = $this->verifiedUser();

        $this->actingAs($me)->get('/media/avatars/2026/12/guess-me.jpg')->assertNotFound();
        $this->actingAs($me)->get('/media/avatars/../../.env')->assertNotFound();
    }
}
