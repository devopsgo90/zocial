@extends('admin.2fa.layout')

@section('title', 'Recovery codes — Zocial Owner Console')

@section('content')
    <div class="brand"><span class="dot"></span> Zocial Owner Console</div>
    <h1>Recovery codes</h1>
    <p class="sub">These 8 codes bypass 2FA if you lose your authenticator app. Each works exactly once. Store them somewhere safe (password manager or offline) before continuing.</p>

    <div class="codes">
        @foreach ($codes as $code)
            <code>{{ $code }}</code>
        @endforeach
    </div>

    <form method="POST" action="{{ route('admin.2fa.recovery-codes.dismiss') }}">
        @csrf
        <button type="submit">I've saved these codes</button>
    </form>

    <p class="note">
        Lost all codes and your authenticator? You'll need shell access to the VPS to run
        <code style="font-size:12px">zocial:owner:reset-2fa</code> and re-enroll.
    </p>

    <div class="sep">
        Rotate recovery codes without losing access — re-enter a current TOTP code:
        <form method="POST" action="{{ route('admin.2fa.recovery-codes.regenerate') }}">
            @csrf
            <label for="regen">Current 6-digit code</label>
            <input id="regen" name="code" type="text" inputmode="numeric" autocomplete="one-time-code"
                   maxlength="32" required placeholder="123456">
            <button type="submit">Generate new codes</button>
        </form>
        @if ($errors->any())
            <div class="alert" style="margin-top:12px">{{ $errors->first('code') }}</div>
        @endif
    </div>
@endsection
