<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateAccountRequest;
use App\Http\Requests\UpdateNotificationPreferencesRequest;
use App\Http\Requests\UpdatePasswordRequest;
use App\Http\Requests\UpdatePrivacyRequest;
use App\Models\User;
use App\Models\UserSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    public function account(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Settings/Account', [
            'account' => [
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'email_verified' => $user->hasVerifiedEmail(),
            ],
            'settings' => UserSettings::forUser($user),
            'sections' => ['account', 'privacy', 'notifications', 'danger'],
        ]);
    }

    public function updateAccount(UpdateAccountRequest $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validated();

        $emailChanged = $data['email'] !== $user->email;

        $user->fill(['name' => $data['name'], 'username' => $data['username']]);

        if ($emailChanged) {
            $user->email = $data['email'];
            $user->email_verified_at = null;
        }

        $user->save();

        if ($emailChanged) {
            $user->sendEmailVerificationNotification();
        }

        return back()->with('success', $emailChanged
            ? 'Account updated. A new verification email was sent.'
            : 'Account updated.');
    }

    public function updatePassword(UpdatePasswordRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $request->user()->forceFill(['password' => $data['password']])->save();

        // Refresh the login session so the user stays signed in everywhere.
        Auth::login($request->user()->fresh(), remember: $request->user()->getRememberToken() !== null);
        $request->session()->regenerate();

        return back()->with('success', 'Password changed successfully.');
    }

    public function updatePrivacy(UpdatePrivacyRequest $request): RedirectResponse
    {
        $settings = UserSettings::forUser($request->user());
        $data = $request->validated();

        $settings->update($data);

        return back()->with('success', 'Privacy settings saved.');
    }

    public function updateNotifications(UpdateNotificationPreferencesRequest $request): RedirectResponse
    {
        $settings = UserSettings::forUser($request->user());
        $data = $request->validated();

        $settings->update($data);

        return back()->with('success', 'Notification preferences saved.');
    }

    public function deactivate(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);

        $user = $request->user();

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $user->delete(); // soft delete — restorable on next login

        return redirect('/')->with('success', 'Your account has been deactivated. Sign in again any time to reactivate it.');
    }
}
