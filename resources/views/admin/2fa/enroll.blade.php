@extends('admin.2fa.layout')

@section('title', 'Enroll 2FA — Zocial Owner Console')

@section('content')
    <div class="brand"><span class="dot"></span> Zocial Owner Console</div>
    <h1>Enroll two-factor authentication</h1>
    <p class="sub">Scan this QR code with your authenticator app (Google Authenticator, Authy, 1Password, etc.), then enter the 6-digit code it shows.</p>

    @if ($errors->any())
        <div class="alert">{{ $errors->first() }}</div>
    @endif

    <img class="qr" src="{{ $qr }}" alt="QR code for authenticator enrollment" width="360" height="360">

    <p class="small">Can't scan? Manual entry key:</p>
    <div class="secret">{{ $secret }}</div>

    <form method="POST" action="{{ route('admin.2fa.enroll.store') }}">
        @csrf
        <label for="code">First code from your authenticator app</label>
        <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" autofocus
               maxlength="32" required value="{{ old('code') }}" placeholder="123456">
        <button type="submit">Confirm &amp; enroll</button>
    </form>

    <p class="note">
        After enrollment you'll see 8 single-use recovery codes — write them down or save them securely.
        You can only view them once.
    </p>
@endsection
