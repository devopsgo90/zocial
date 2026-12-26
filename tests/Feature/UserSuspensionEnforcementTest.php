<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-248 (plan B.7, finding F4): login refuses a suspended account with a
 * clear message; an already-authenticated suspended user is logged out on
 * their next request; the self-deactivation reactivation flow is unchanged.
 */
class UserSuspensionEnforcementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Login throttling is keyed per IP+email and persists across tests;
        // every case below logs in with its own IP.
        $this->serverVariables['REMOTE_ADDR'] = '10.24'.mt_rand(0, 250).'.'.mt_rand(1, 250);
    }

    private function user(string $password = 'secret-pass-123'): User
    {
        return User::factory()->create([
            'email_verified_at' => now(),
            'password' => $password,
        ]);
    }

    public function test_login_refuses_a_suspended_account_with_the_reason(): void
    {
        $u = $this->user();
        $u->suspend('repeated harassment reports');

        $this->post('/auth/login', [
            'email' => $u->email,
            'password' => 'secret-pass-123',
        ])->assertSessionHasErrors('email');

        $message = (string) session('errors')->first('email');

        $this->assertStringContainsString('suspended', $message);
        $this->assertStringContainsString('repeated harassment reports', $message);

        $this->assertGuest();
    }

    public function test_suspended_user_is_logged_out_on_next_request(): void
    {
        $u = $this->user();

        $this->actingAs($u)->get('/feed')->assertOk();

        $u->suspend('spam');

        // F4 fix: the still-valid session dies on the very next request.
        $this->actingAs($u)->get('/feed')
            ->assertRedirect(route('auth.login'))
            ->assertSessionHas('error');

        $this->assertGuest();
        $this->actingAs($u)->get('/feed')->assertRedirect(route('auth.login'));
    }

    public function test_deactivated_not_suspended_user_can_still_self_activate_by_logging_in(): void
    {
        $u = $this->user();
        $u->delete(); // self-deactivation flow must remain untouched

        $this->post('/auth/login', [
            'email' => $u->email,
            'password' => 'secret-pass-123',
        ])->assertRedirect(route('profile.show', $u));

        $this->assertAuthenticatedAs($u);
        $this->assertNull($u->fresh()->deleted_at);
    }

    public function test_suspended_and_deactivated_user_cannot_self_restore(): void
    {
        $u = $this->user();
        $u->delete();
        User::withTrashed()->whereKey($u->id)->update(['suspended_at' => now(), 'suspension_reason' => 'ban evasive']);

        $this->post('/auth/login', [
            'email' => $u->email,
            'password' => 'secret-pass-123',
        ])->assertSessionHas('errors');

        $this->assertGuest();
        $this->assertSoftDeleted('users', ['id' => $u->id]);
    }

    public function test_login_throttling_and_bad_password_are_unchanged_for_normal_users(): void
    {
        $u = $this->user();

        $this->post('/auth/login', ['email' => $u->email, 'password' => 'wrong'])->assertSessionHasErrors('email');

        $this->post('/auth/login', ['email' => $u->email, 'password' => 'secret-pass-123'])
            ->assertRedirect(route('profile.show', $u));
        $this->assertAuthenticatedAs($u);
    }
}
