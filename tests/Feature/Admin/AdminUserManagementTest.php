<?php

namespace Tests\Feature\Admin;

use App\Models\AdminAuditLog;
use App\Models\ContentModeration;
use App\Models\Post;
use App\Models\User;
use App\Notifications\AccountStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * TASK-249/250/251 — owner user management: list/search/filter/sort,
 * detail with posts+statuses, suspend (reason required, audited, notified,
 * enforced end-to-end), reactivate — and the standing rule that the portal
 * contains NO delete/edit action for users.
 */
class AdminUserManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    private function provisionAndLoginOwner(): void
    {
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

    private function admin(string $method, string $path, array $data = []): TestResponse
    {
        return $this->call($method, 'http://'.config('admin.domain').$path, $data);
    }

    /**
     * Absolute main-host URL: after any $this->call() with the admin host,
     * relative test requests would inherit that host and hit the boundary.
     */
    private function mainUrl(string $path): string
    {
        return rtrim((string) config('app.url'), '/').$path;
    }

    private function pageProps(TestResponse $response): array
    {
        return $response->original->getData()['page']['props'];
    }

    private function makeUser(string $username, array $attrs = []): User
    {
        return User::factory()->create(array_merge([
            'email_verified_at' => now(),
            'username' => $username,
        ], $attrs));
    }

    public function test_list_requires_an_owner(): void
    {
        $this->admin('GET', '/users')->assertRedirect('http://'.config('admin.domain').'/login');

        $this->makeUser('someone');
        // A social session is not an owner: auth:owner sends it to the admin
        // login (the host boundary only 404s NON-admin routes on this host).
        $this->actingAs($this->makeUser('social'))->get('http://'.config('admin.domain').'/users')->assertRedirect();
    }

    public function test_list_search_filters_sort_and_counts(): void
    {
        $this->provisionAndLoginOwner();

        $alice = $this->makeUser('alice', ['name' => 'Alice Wonder', 'email' => 'alice@example.com']);
        $bob = $this->makeUser('bob', ['name' => 'Bob Builder']);
        $ghost = $this->makeUser('ghost', ['name' => ' Gone User']);
        $ghost->delete();

        // A flagged post must still be counted (owner-facing totals).
        $post = Post::factory()->create(['user_id' => $alice->id, 'moderation_status' => 'flagged']);
        $this->assertNotNull($post->id);

        $props = $this->pageProps($this->admin('GET', '/users'));
        $this->assertCount(3, $props['users']);
        $this->assertSame(3, $props['counts']['all']);
        $this->assertSame(1, $props['counts']['deactivated']);

        $aliceRow = collect($props['users'])->firstWhere('id', $alice->id);
        $this->assertSame('active', $aliceRow['status']);
        $this->assertSame(1, $aliceRow['posts_count'], 'flagged posts count for the owner');

        $search = $this->pageProps($this->admin('GET', '/users?q=bob'));
        $this->assertSame([$bob->id], array_column($search['users'], 'id'));

        $email = $this->pageProps($this->admin('GET', '/users?q=ALICE@EXAMPLE.COM'));
        $this->assertSame([$alice->id], array_column($email['users'], 'id'), 'search is by email too and case-insensitive');

        $deactivated = $this->pageProps($this->admin('GET', '/users?status=deactivated'));
        $this->assertSame([$ghost->id], array_column($deactivated['users'], 'id'));

        $asc = $this->pageProps($this->admin('GET', '/users?sort=username&direction=asc'));
        $this->assertSame(['alice', 'bob', 'ghost'], array_column($asc['users'], 'username'));
    }

    public function test_detail_shows_profile_activity_and_deactivated_users(): void
    {
        $this->provisionAndLoginOwner();

        $target = $this->makeUser('detailed');
        $flagged = Post::factory()->create(['user_id' => $target->id, 'moderation_status' => 'flagged']);
        ContentModeration::create([
            'moderatable_type' => Post::class,
            'moderatable_id' => $flagged->id,
            'status' => 'flagged',
            'categories' => ['harassment'],
            'risk_score' => 0.9,
            'decided_by_owner' => false,
        ]);
        $gone = $this->makeUser('vanished');
        $gone->delete();

        $props = $this->pageProps($this->admin('GET', "/users/{$target->id}"));

        $this->assertSame('detailed', $props['user']['username']);
        $this->assertCount(1, $props['posts']);
        $this->assertSame('flagged', $props['posts'][0]['moderation_status']);
        $this->assertGreaterThanOrEqual(1, $props['user']['moderation_cases']);

        // Deactivated accounts are inspectable (implicit binding would 404).
        $this->admin('GET', "/users/{$gone->id}")->assertOk();
    }

    public function test_suspend_requires_reason_and_confirm_then_audits_notifies_and_enforces(): void
    {
        $this->provisionAndLoginOwner();
        $target = $this->makeUser('noisy');

        // Missing reason / missing confirm -> rejected, untouched.
        $this->admin('POST', "/users/{$target->id}/suspend", ['confirm' => 1])->assertSessionHasErrors('reason');
        $this->admin('POST', "/users/{$target->id}/suspend", ['reason' => 'harassment'])->assertSessionHasErrors('confirm');
        $this->assertFalse($target->fresh()->isSuspended());

        $this->admin('POST', "/users/{$target->id}/suspend", ['reason' => 'harassment reports', 'confirm' => 1])
            ->assertRedirect();

        $fresh = $target->fresh();
        $this->assertTrue($fresh->isSuspended());
        $this->assertSame('harassment reports', $fresh->suspension_reason);

        // Audited.
        $audit = AdminAuditLog::where('action', 'users.suspended')
            ->where('target_type', User::class)
            ->where('target_id', $target->id)
            ->firstOrFail();
        $this->assertSame('harassment reports', $audit->metadata['reason']);

        // Notified (platform actor).
        Notification::assertSentTo($target, AccountStatus::class);

        // And visible on the owner detail page with the action history —
        // asserted BEFORE the user-site enforcement check because in tests
        // both guards share one session store and the forced logout
        // invalidates it (in production the host-only cookies separate them).
        $props = $this->pageProps($this->admin('GET', "/users/{$target->id}"));
        $this->assertSame('suspended', $props['user']['status']);
        $this->assertSame('harassment reports', $props['user']['suspension_reason']);
        $this->assertSame('users.suspended', $props['actions'][0]['label']);

        // Enforced on the user site end-to-end. fresh(): actingAs would
        // otherwise hand the guard a pre-suspension instance; a real session
        // re-reads the user from the DB on every request.
        $this->actingAs($target->fresh())->get($this->mainUrl('/feed'))->assertRedirect(route('auth.login'));
    }

    public function test_reactivate_lifts_suspension_with_confirm_audit_and_notice(): void
    {
        $this->provisionAndLoginOwner();
        $target = $this->makeUser('returning');
        $target->suspend('mistake');

        $this->admin('POST', "/users/{$target->id}/reactivate")->assertSessionHasErrors('confirm');

        $this->admin('POST', "/users/{$target->id}/reactivate", ['confirm' => 1])->assertRedirect();

        $fresh = $target->fresh();
        $this->assertFalse($fresh->isSuspended());
        $this->assertNull($fresh->suspension_reason);

        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'users.reactivated',
            'target_type' => User::class,
            'target_id' => $target->id,
        ]);
        Notification::assertSentTo($fresh, AccountStatus::class);

        // Back on the site.
        $this->actingAs($fresh)->get($this->mainUrl('/feed'))->assertOk();
    }

    public function test_no_delete_or_edit_route_for_users_exists_anywhere(): void
    {
        $offending = [];
        $userRoutes = [];

        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();

            if (str_starts_with($name, 'admin.users.')) {
                $userRoutes[$name] = $route->methods();

                if (preg_match('/(delete|destroy|edit|update)/', $name) || array_intersect(['DELETE', 'PUT', 'PATCH'], $route->methods())) {
                    $offending[] = $name;
                }
            }
        }

        $this->assertSame([], $offending, 'the owner portal must never offer user delete/edit endpoints');
        $this->assertEqualsCanonicalizing(
            ['admin.users.index', 'admin.users.show', 'admin.users.suspend', 'admin.users.reactivate'],
            array_keys($userRoutes),
        );
    }
}
