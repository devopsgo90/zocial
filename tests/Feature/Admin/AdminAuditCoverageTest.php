<?php

namespace Tests\Feature\Admin;

use App\Models\AdminAuditLog;
use App\Models\Advertisement;
use App\Models\ContentModeration;
use App\Models\OwnerAccount;
use App\Models\Post;
use App\Models\User;
use App\Services\Moderation\ModerationSettings;
use Database\Factories\PostFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * TASK-255 — audit coverage gate.
 *
 * 1. Completeness: the set of mutating (POST/PUT/PATCH/DELETE) admin route
 *    names must equal the reviewed matrix — a new side-effecting route
 *    cannot ship without being listed here (and thereby audited) first.
 * 2. Behavior: every mutating route is exercised with valid input and its
 *    admin_audit_logs row must appear.
 */
class AdminAuditCoverageTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'correct-horse-battery';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
    }

    public function test_the_mutating_admin_surface_is_exactly_the_reviewed_matrix(): void
    {
        $mutating = [];

        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();

            if (str_starts_with($name, 'admin.') && array_diff($route->methods(), ['GET', 'HEAD'])) {
                $mutating[] = $name;
            }
        }

        sort($mutating);

        $this->assertSame(self::matrix(), $mutating, 'admin routes with side effects changed: review their audit coverage');
    }

    public function test_every_mutating_admin_route_writes_an_audit_row(): void
    {
        $owner = $this->provisionOwner();
        $this->loginOwner();
        $this->assertAudit('owner.login'); // login.attempt — plain password path

        // --- moderation center -------------------------------------------
        [$mod] = $this->flaggedPost('I want to kill you');
        $this->admin('POST', "/moderation/{$mod->id}/approve", ['confirm' => 1, 'note' => 'fine']);
        $this->assertAudit('moderation.approved');

        [$mod] = $this->flaggedPost('second flagged text here');
        $this->admin('POST', "/moderation/{$mod->id}/reject", ['confirm' => 1, 'note' => 'stays out']);
        $this->assertAudit('moderation.rejected');

        [$mod] = $this->flaggedPost('third flagged text here');
        $this->admin('POST', "/moderation/{$mod->id}/remove", ['confirm' => 1, 'note' => 'take it down']);
        $this->assertAudit('moderation.removed');

        $this->admin('POST', '/moderation/settings', $this->moderationSettingsPayload())->assertRedirect();
        $this->assertAudit('moderation.settings.update');

        // --- ads CRUD ------------------------------------------------------
        $this->admin('POST', '/ads', $this->adPayload())->assertRedirect();
        $this->assertAudit('ads.created');
        $adId = Advertisement::query()->latest('id')->value('id');

        $this->admin('POST', "/ads/{$adId}", $this->adPayload(['title' => 'Renamed ad']))->assertRedirect();
        $this->assertAudit('ads.updated');

        $this->admin('POST', "/ads/{$adId}/status", ['is_active' => '0'])->assertRedirect();
        $this->assertAudit('ads.status');

        $this->admin('POST', "/ads/{$adId}/delete")->assertRedirect();
        $this->assertAudit('ads.deleted');

        // --- users ----------------------------------------------------------
        $target = User::factory()->create(['email_verified_at' => now(), 'username' => 'suspendme']);
        $this->admin('POST', "/users/{$target->id}/suspend", ['reason' => 'abuse', 'confirm' => 1])->assertRedirect();
        $this->assertAudit('users.suspended');
        $this->admin('POST', "/users/{$target->id}/reactivate", ['confirm' => 1])->assertRedirect();
        $this->assertAudit('users.reactivated');

        // --- settings hub (TASK-254) -----------------------------------------
        $this->admin('POST', '/settings', $this->runtimeSettingsPayload())->assertRedirect();
        $this->assertAudit('settings.updated');

        // --- 2FA: dismiss + standalone reauth while the session is stable ------
        $this->admin('POST', '/2fa/recovery-codes/dismiss')->assertRedirect();
        $this->assertAudit('owner.recovery_codes.dismissed');

        $this->admin('POST', '/password/reauth', ['current_password' => self::PASSWORD])->assertRedirect();
        $this->assertAudit('owner.password.reauth');

        // --- real enrollment flow (EnsureOwner rejects out-of-band 2FA flips) ---
        $this->admin('POST', '/2fa/reset', ['current_password' => self::PASSWORD])
            ->assertRedirect(route('admin.login', absolute: false));
        $this->assertAudit('owner.2fa.reset');
        $this->assertGuest('owner');

        // login.attempt → pending enroll → enroll
        $this->admin('POST', '/login', ['email' => 'owner@example.com', 'password' => self::PASSWORD])
            ->assertRedirect(route('admin.2fa.enroll', absolute: false));
        $this->assertAudit('owner.password_verified_pending_2fa');

        $pendingSecret = $owner->fresh()->two_factor_secret;
        $this->assertNotNull($pendingSecret);

        $this->admin('POST', '/2fa/enroll', ['code' => $this->currentCode($pendingSecret)])
            ->assertRedirect(route('admin.2fa.recovery-codes', absolute: false));
        $this->assertAudit('owner.2fa_enrolled');

        // regenerate now passes EnsureOwner (2FA verified in this session)
        $this->admin('POST', '/2fa/recovery-codes/regenerate', [
            'code' => $this->currentCode($owner->fresh()->two_factor_secret),
            'current_password' => self::PASSWORD,
        ])->assertRedirect();
        $this->assertAudit('owner.2fa_recovery_codes_regenerated');

        // --- logout, then a confirmed login through the challenge -----------------
        $this->admin('POST', '/logout')->assertRedirect(route('admin.login', absolute: false));
        $this->assertAudit('owner.logout');

        $this->admin('POST', '/login', ['email' => 'owner@example.com', 'password' => self::PASSWORD])
            ->assertRedirect(route('admin.2fa.challenge', absolute: false));

        $this->admin('POST', '/2fa/challenge', ['code' => $this->currentCode($owner->fresh()->two_factor_secret)])
            ->assertRedirect(route('admin.dashboard', absolute: false));
        $this->assertAudit('owner.login');

        // --- password change (last: it changes the credential) ---------------------
        $this->admin('POST', '/settings/password', [
            'current_password' => self::PASSWORD,
            'password' => 'brand-new-horse-42',
            'password_confirmation' => 'brand-new-horse-42',
        ])->assertRedirect();
        $this->assertAudit('owner.password.changed');
    }

    /** Sorted list of every mutating admin route name. */
    private static function matrix(): array
    {
        return [
            'admin.2fa.challenge.store',
            'admin.2fa.enroll.store',
            'admin.2fa.recovery-codes.dismiss',
            'admin.2fa.recovery-codes.regenerate',
            'admin.2fa.reset',
            'admin.ads.destroy',
            'admin.ads.status',
            'admin.ads.store',
            'admin.ads.update',
            'admin.login.attempt',
            'admin.logout',
            'admin.moderation.approve',
            'admin.moderation.reject',
            'admin.moderation.remove',
            'admin.moderation.settings.update',
            'admin.password.reauth.store',
            'admin.settings.password.update',
            'admin.settings.update',
            'admin.users.reactivate',
            'admin.users.suspend',
        ];
    }

    // -- helpers -------------------------------------------------------------

    private function provisionOwner(): OwnerAccount
    {
        $this->artisan('zocial:owner:provision', [
            '--email' => 'owner@example.com',
            '--name' => 'Portal Owner',
            '--password' => self::PASSWORD,
            '--without-2fa' => true,
        ])->assertExitCode(0);

        return OwnerAccount::where('email', 'owner@example.com')->firstOrFail();
    }

    private function loginOwner(): void
    {
        $this->admin('POST', '/login', ['email' => 'owner@example.com', 'password' => self::PASSWORD])
            ->assertRedirect('/dashboard');
    }

    private function admin(string $method, string $path, array $data = []): TestResponse
    {
        return $this->call($method, 'http://'.config('admin.domain').$path, $data);
    }

    private function assertAudit(string $action): void
    {
        $this->assertGreaterThan(
            0,
            AdminAuditLog::where('action', $action)->count(),
            "action [{$action}] was never audited",
        );
    }

    /** @return array{0: ContentModeration, 1: Post} */
    private function flaggedPost(string $content): array
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $post = (new PostFactory)->create([
            'user_id' => $user->id,
            'content' => $content,
            'moderation_status' => 'flagged',
        ]);

        $mod = ContentModeration::create([
            'moderatable_type' => Post::class,
            'moderatable_id' => $post->id,
            'status' => 'flagged',
            'categories' => ['threats'],
            'risk_score' => 0.9,
            'decided_by_owner' => false,
        ]);

        return [$mod, $post];
    }

    private function moderationSettingsPayload(): array
    {
        $defaults = ModerationSettings::load();

        return [
            'thresholds' => $defaults->thresholds,
            'enabled_categories' => $defaults->enabledCategories,
            'hold_all_media' => '0',
            'pending_stale_seconds' => 600,
            'video_frame_interval' => 3,
            'video_max_frames' => 12,
        ];
    }

    private function runtimeSettingsPayload(): array
    {
        return [
            'poll_online' => 10,
            'poll_activity' => 15,
            'poll_charts' => 60,
            'online_timeout' => 90,
            'banner_max_mb' => '6',
            'video_max_mb' => '40',
            'video_max_seconds' => 45,
            'total_quota_gb' => '4',
            'impression_dedupe_minutes' => 30,
            'feed_every_n_posts' => 6,
            'ip_allowlist' => "198.51.100.7\n203.0.113.9",
        ];
    }

    private function adPayload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Audit ad',
            'format' => 'banner',
            'placement' => 'sidebar_banner',
            'destination_url' => 'https://example.com/launch',
            'starts_at' => now()->subHour()->format('Y-m-d\TH:i'),
            'ends_at' => now()->addHour()->format('Y-m-d\TH:i'),
            'is_active' => '1',
            'media' => UploadedFile::fake()->image('creative.webp', 320, 200),
        ], $overrides);
    }

    private function currentCode(string $secret): string
    {
        return (string) app(Google2FA::class)->getCurrentOtp($secret);
    }
}
