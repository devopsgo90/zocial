<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HealthAndMaintenanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_probe_is_public_and_reports_all_checks_green(): void
    {
        $response = $this->getJson('/health')->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonStructure(['status', 'time', 'checks' => ['database', 'redis', 'storage', 'queue']]);

        // no internals leakage
        $payload = json_encode($response->json());
        static::assertStringNotContainsString('pgsql', $payload);
        static::assertStringNotContainsString('127.0.0.1', $payload);
        static::assertStringNotContainsString(base_path(), $payload);
    }

    public function test_scheduler_entries_are_defined_for_maintenance_commands(): void
    {
        $output = $this->artisan('schedule:list')->run();

        $listed = trim(shell_exec('php artisan schedule:list 2>&1') ?? '');

        static::assertSame(0, $output);
        static::assertStringContainsString('zocial:purge-deleted', $listed);
        static::assertStringContainsString('queue:prune-failed', $listed);
    }

    public function test_purge_command_dry_run_never_touches_fresh_deletions(): void
    {
        $user = User::factory()->create();
        $user->delete(); // deleted_at = now, inside the 30-day grace window

        $this->artisan('zocial:purge-deleted --dry-run')
            ->expectsOutputToContain('purged 0 expired account(s)')
            ->assertSuccessful();

        static::assertSoftDeleted('users', ['id' => $user->id]);
    }

    public function test_purge_command_force_deletes_expired_accounts_and_cascades(): void
    {
        $user = User::factory()->create();
        $post = \App\Models\Post::factory()->for($user, 'user')->create();
        $user->forceFill(['deleted_at' => now()->subDays(31)])->save();

        $this->artisan('zocial:purge-deleted')
            ->expectsOutputToContain('purged 1 expired account(s)')
            ->assertSuccessful();

        static::assertDatabaseMissing('users', ['id' => $user->id]);
        static::assertDatabaseMissing('posts', ['id' => $post->id]);
    }

    public function test_email_verification_gate_is_active_by_default(): void
    {
        $unverified = \App\Models\User::factory()->create(['email_verified_at' => null]);

        // Requirement default (REQUIRE_EMAIL_VERIFICATION unset/true): the
        // app-route group must carry the 'verified' middleware...
        static::assertTrue((bool) config('app.require_email_verification'));
        $feed = $this->app['router']->getRoutes()->match(\Illuminate\Http\Request::create('/feed', 'GET'));
        static::assertContains('verified', $feed->gatherMiddleware());

        // ...and actually redirect an unverified user.
        $this->actingAs($unverified)->get('/feed')->assertRedirect('/auth/email/verify');

        // Verified users are unaffected.
        $verified = \App\Models\User::factory()->create();
        $this->actingAs($verified)->get('/feed')->assertOk();
    }
}
