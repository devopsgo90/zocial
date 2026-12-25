<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthenticatedSessionController extends Controller
{
    public function store(LoginRequest $request): RedirectResponse
    {
        $credentials = $request->validated();
        $remember = (bool) ($credentials['remember'] ?? false);

        // Deactivated (soft-deleted) accounts may be reactivated with correct credentials.
        if (! Auth::attempt(['email' => $credentials['email'], 'password' => $credentials['password'], 'is_active' => true], $remember)) {
            $trashed = User::onlyTrashed()->where('email', $credentials['email'])->first();

            if ($trashed && Hash::check($credentials['password'], $trashed->password)) {
                $trashed->restore();
                Auth::login($trashed, $remember);
                $request->session()->regenerate();

                return redirect(route('profile.show', $trashed))
                    ->with('info', 'Your account has been reactivated.');
            }

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        $request->session()->regenerate();

        auth()->user()->forceFill(['last_seen_at' => now()])->saveQuietly();

        return redirect()->intended(route('profile.show', auth()->user()));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->user()?->currentAccessToken()?->delete(); // web session has no token; safe no-op pattern

        return redirect('/')->with('success', 'You have been logged out.');
    }
}
