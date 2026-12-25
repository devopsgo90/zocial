<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserSettings;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_user_can_register_and_is_logged_in(): void
    {
        Notification::fake();

        $response = $this->post('/auth/register', [
            'name' => 'Test Person',
            'username' => 'testperson',
            'email' => 'test@zocial.test',
            'password' => 'Sup3rSecret!',
            'password_confirmation' => 'Sup3rSecret!',
            'terms' => true,
        ]);

        $response->assertRedirect(route('profile.show', User::firstOrFail()));
        $this->assertAuthenticated();

        $user = User::whereEmail('test@zocial.test')->firstOrFail();
        $this->assertDatabaseHas('user_settings', ['user_id' => $user->id]);

        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_username_rules_reject_invalid_and_reserved(): void
    {
        Notification::fake();

        foreach ([
            ['username' => 'ab', 'why' => 'too short'],
            ['username' => 'UPPERCASE', 'why' => 'uppercase'],
            ['username' => 'admin', 'why' => 'reserved'],
        ] as $case) {
            $response = $this->post('/auth/register', [
                'name' => 'X Y',
                'username' => $case['username'],
                'email' => "case-{$case['why']}@zocial.test",
                'password' => 'Sup3rSecret!',
                'password_confirmation' => 'Sup3rSecret!',
                'terms' => true,
            ]);
            $response->assertSessionHasErrors('username', $case['why']);
        }
    }

    public function test_password_is_hashed_on_registration(): void
    {
        Notification::fake();

        $this->post('/auth/register', [
            'name' => 'Hash Check',
            'username' => 'hashcheck',
            'email' => 'hash@zocial.test',
            'password' => 'Sup3rSecret!',
            'password_confirmation' => 'Sup3rSecret!',
            'terms' => true,
        ]);

        $user = User::whereEmail('hash@zocial.test')->firstOrFail();
        $this->assertNotSame('Sup3rSecret!', $user->password);
        $this->assertStringStartsWith('$2y$', $user->password);
    }

    public function test_users_can_login_with_correct_credentials(): void
    {
        $user = User::factory()->create(['password' => 'Sup3rSecret!']);

        $this->post('/auth/login', ['email' => $user->email, 'password' => 'Sup3rSecret!'])
            ->assertRedirect(route('profile.show', $user));

        $this->assertAuthenticatedAs($user);
    }

    public function test_users_cannot_login_with_wrong_password(): void
    {
        $user = User::factory()->create(['password' => 'Sup3rSecret!']);

        $this->post('/auth/login', ['email' => $user->email, 'password' => 'wrong'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_login_is_rate_limited_after_five_failures(): void
    {
        $user = User::factory()->create(['password' => 'Sup3rSecret!']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/auth/login', ['email' => $user->email, 'password' => 'wrong']);
        }

        $this->post('/auth/login', ['email' => $user->email, 'password' => 'wrong'])
            ->assertStatus(429);
    }

    public function test_guests_are_redirected_from_protected_pages(): void
    {
        $this->get('/feed')->assertRedirect('/auth/login');
        $this->get('/settings/account')->assertRedirect('/auth/login');
        $this->get('/u/someone')->assertRedirect('/auth/login');
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/auth/logout')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_email_verification_flow(): void
    {
        Notification::fake();

        $user = User::factory()->unverified()->create();
        $this->actingAs($user);

        // unverified cannot access feed
        $this->get('/feed')->assertRedirect(route('verification.notice'));

        $this->post('/auth/email/verification-notification')->assertRedirect();
        Notification::assertSentTo($user, VerifyEmail::class);

        $verificationUrl = $this->verificationUrl($user);
        $this->get($verificationUrl)->assertRedirect(route('profile.show', $user));

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->get('/feed')->assertOk();
    }

    public function test_password_reset_flow(): void
    {
        Notification::fake();

        $user = User::factory()->create(['password' => 'Sup3rSecret!']);
        $this->post('/auth/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $response = $this->post('/auth/reset-password', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'N3wSecretPass!',
                'password_confirmation' => 'N3wSecretPass!',
            ]);

            $response->assertSessionHasNoErrors();

            return true;
        });

        $this->assertTrue(
            \Illuminate\Support\Facades\Auth::attempt(['email' => $user->email, 'password' => 'N3wSecretPass!'])
        );
    }

    public function test_authenticated_user_can_update_password_requiring_current(): void
    {
        $user = User::factory()->create(['password' => 'Sup3rSecret!']);
        $this->actingAs($user);

        // wrong current password rejected
        $this->patch('/settings/password', [
            'current_password' => 'bogus',
            'password' => 'An0therSecret!',
            'password_confirmation' => 'An0therSecret!',
        ])->assertSessionHasErrors('current_password');

        $this->patch('/settings/password', [
            'current_password' => 'Sup3rSecret!',
            'password' => 'An0therSecret!',
            'password_confirmation' => 'An0therSecret!',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(\Illuminate\Support\Facades\Auth::attempt(['email' => $user->email, 'password' => 'An0therSecret!']));
    }

    public function test_privacy_and_notification_settings_persist(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        UserSettings::create(['user_id' => $user->id]);

        $this->patch('/settings/privacy', [
            'profile_visibility' => 'friends',
            'privacy_default' => 'private',
            'show_friend_list' => false,
        ])->assertSessionHasNoErrors();

        $this->patch('/settings/notifications', [
            'notify_friend_requests' => true,
            'notify_likes' => false,
            'notify_comments' => true,
            'notify_shares' => false,
            'notify_messages' => true,
        ])->assertSessionHasNoErrors();

        $settings = $user->settings()->first();
        $this->assertSame('friends', $settings->profile_visibility);
        $this->assertFalse($settings->show_friend_list);
        $this->assertFalse($settings->notify_likes);
        $this->assertTrue($settings->notify_messages);
    }

    public function test_deactivation_soft_deletes_and_relogin_reactivates(): void
    {
        $user = User::factory()->create(['password' => 'Sup3rSecret!']);
        $this->actingAs($user);

        $this->post('/settings/deactivate', ['password' => 'Sup3rSecret!'])->assertRedirect('/');
        $this->assertGuest();
        $this->assertSoftDeleted('users', ['id' => $user->id]);

        // soft-deleted user cannot be found for profile
        $this->actingAs(User::withTrashed()->find($user->id));
        $this->get('/u/'.$user->username)->assertNotFound();
        $this->post('/auth/logout')->assertRedirect('/');

        // reactivation via login
        $this->post('/auth/login', ['email' => $user->email, 'password' => 'Sup3rSecret!'])
            ->assertRedirect(route('profile.show', $user));
        $this->assertNotSoftDeleted('users', ['id' => $user->id]);
        $this->assertAuthenticated();
    }

    public function test_private_media_requires_auth_and_valid_path(): void
    {
        $user = User::factory()->create();

        $this->get('/media/avatars/2026/12/whatever.jpg')->assertRedirect('/auth/login');

        $this->actingAs($user)
            ->get('/media/avatars/../../.env')
            ->assertNotFound();
    }

    private function verificationUrl($user): string
    {
        return \Illuminate\Support\Facades\URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );
    }


    public function test_register_rejects_duplicate_email_and_username(): void
    {
        Notification::fake();
        User::factory()->create(['email' => 'dup@zocial.test', 'username' => 'dupuser']);

        $this->post('/auth/register', [
            'name' => 'Dup Person',
            'username' => 'brandnew',
            'email' => 'dup@zocial.test',
            'password' => 'Sup3rSecret!',
            'password_confirmation' => 'Sup3rSecret!',
            'terms' => true,
        ])->assertSessionHasErrors('email');

        $this->post('/auth/register', [
            'name' => 'Dup Person',
            'username' => 'dupuser',
            'email' => 'f-'.uniqid().'@zocial.test',
            'password' => 'Sup3rSecret!',
            'password_confirmation' => 'Sup3rSecret!',
            'terms' => true,
        ])->assertSessionHasErrors('username');

        static::assertDatabaseCount('users', 1);
    }

    public function test_register_requires_terms_and_valid_password(): void
    {
        Notification::fake();

        $base = [
            'name' => 'Terms Person',
            'username' => 'termsperson',
            'email' => 'terms@zocial.test',
            'password' => 'Sup3rSecret!',
            'password_confirmation' => 'Sup3rSecret!',
        ];

        $this->post('/auth/register', $base)->assertSessionHasErrors('terms');
        $this->post('/auth/register', [...$base, 'password_confirmation' => 'Different#1', 'terms' => true])
            ->assertSessionHasErrors('password');
        $this->post('/auth/register', [
            ...$base, 'password' => 'sh0rt!', 'password_confirmation' => 'sh0rt!', 'terms' => true,
        ])->assertSessionHasErrors('password');

        static::assertDatabaseCount('users', 0);
    }

    public function test_login_with_unknown_email_fails_on_email_field(): void
    {
        $this->post('/auth/login', [
            'email' => 'ghost@zocial.test',
            'password' => 'Sup3rSecret!',
        ])->assertSessionHasErrors('email');
    }

    public function test_guest_cannot_logout_and_is_redirected(): void
    {
        $this->post('/auth/logout')->assertRedirect();
    }

    public function test_password_change_rejects_wrong_current_password(): void
    {
        $me = User::factory()->create(['password' => 'Sup3rSecret!']);

        $this->actingAs($me)->patch('/settings/password', [
            'current_password' => 'WrongPass#1',
            'password' => 'FreshPass#1',
            'password_confirmation' => 'FreshPass#1',
        ])->assertSessionHasErrors('current_password');

        static::assertTrue(\Illuminate\Support\Facades\Hash::check('Sup3rSecret!', $me->fresh()->password));
    }

    public function test_profile_update_rejects_taken_username(): void
    {
        $me = User::factory()->create();
        User::factory()->create(['username' => 'takenname']);

        $this->actingAs($me)->patch('/settings/profile', [
            'name' => 'Renamed User',
            'username' => 'takenname',
        ])->assertSessionHasErrors('username');

        static::assertDatabaseHas('users', ['id' => $me->id, 'username' => $me->username]);
    }

    public function test_forgot_password_unknown_email_never_creates_token(): void
    {
        $this->post('/auth/forgot-password', ['email' => 'nobody@zocial.test'])
            ->assertRedirect()
            ->assertSessionHas('status');

        static::assertDatabaseCount('password_reset_tokens', 0);
    }
}
