@extends('admin.2fa.layout')

@section('title', 'Verify code — Zocial Owner Console')

@section('content')
    <div class="brand"><span class="dot"></span> Zocial Owner Console</div>
    <h1>Two-factor code</h1>
    <p class="sub">Password accepted for {{ $email }}. Enter the 6-digit code from your authenticator app — or one of your single-use recovery codes.</p>

    @if ($errors->any())
        <div class="alert">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('admin.2fa.challenge.store') }}">
        @csrf
        <label for="code">Authentication code</label>
        <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" autofocus
               maxlength="32" required value="{{ old('code') }}" placeholder="123456 or recovery code">
        <button type="submit">Verify &amp; sign in</button>
    </form>

    <p class="note">
        Lost your device? Use a recovery code instead.<br>
        <a href="{{ route('admin.login') }}">Cancel — back to sign in</a>
    </p>
@endsection
