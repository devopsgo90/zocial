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
        Rotate recovery codes without losing access — re-enter a current TOTP code
        @if($requirePassword ?? false)
        and your account password:
        @else
        (your password confirmation from the last 10 minutes covers the password part):
        @endif
        <form method="POST" action="{{ route('admin.2fa.recovery-codes.regenerate') }}">
            @csrf
            <label for="regen">Current 6-digit code</label>
            <input id="regen" name="code" type="text" inputmode="numeric" autocomplete="one-time-code"
                   maxlength="32" required placeholder="123456">
            <label for="regen-pw">Account password</label>
            <input id="regen-pw" name="current_password" type="password" autocomplete="current-password" @if($requirePassword ?? false) required @endif>
            <button type="submit">Generate new codes</button>
        </form>
        @if ($errors->any())
            <div class="alert" style="margin-top:12px">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif
    </div>

    <div class="sep">
        Reset 2FA — revokes the current authenticator and recovery codes; you
        re-enroll on the next sign-in. Requires password confirmation:
        <form method="POST" action="{{ route('admin.2fa.reset') }}">
            @csrf
            <label for="reset-pw">Account password</label>
            <input id="reset-pw" name="current_password" type="password" autocomplete="current-password" required>
            <button type="submit">Reset 2FA</button>
        </form>
    </div>
@endsection
