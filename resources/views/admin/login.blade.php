<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Zocial Owner Console — Sign in</title>
    <style>
        :root { --purple: #7c3aed; --dark: #1e1b4b; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
               background: #f4f4f8; color: #181825; min-height: 100vh; display: flex; align-items: center; justify-content: center; }
        .card { background: #fff; width: 100%; max-width: 400px; margin: 24px; padding: 32px; border-radius: 16px;
                box-shadow: 0 10px 40px rgba(30,27,75,.12); border: 1px solid #e9e9f2; }
        .brand { display: flex; align-items: center; gap: 10px; font-weight: 700; color: var(--dark); font-size: 18px; }
        .dot { width: 12px; height: 12px; border-radius: 50%; background: var(--purple); }
        h1 { font-size: 20px; margin: 18px 0 4px; }
        .sub { color: #6b6b85; font-size: 14px; margin: 0 0 20px; }
        label { display: block; font-size: 13px; font-weight: 600; margin: 14px 0 6px; }
        input[type=email], input[type=password] { width: 100%; padding: 11px 12px; border: 1px solid #d6d6e4;
               border-radius: 10px; font-size: 15px; background: #fbfbfe; }
        input:focus { outline: 2px solid var(--purple); border-color: transparent; }
        button { width: 100%; margin-top: 22px; padding: 12px; border: 0; border-radius: 10px; background: var(--purple);
                color: #fff; font-size: 15px; font-weight: 600; cursor: pointer; }
        button:hover { background: #6d28d9; }
        .alert { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; padding: 10px 12px;
                border-radius: 10px; font-size: 14px; margin-bottom: 4px; }
        .note { margin-top: 22px; font-size: 12px; color: #8b8ba3; line-height: 1.5; }
    </style>
</head>
<body>
<div class="card">
    <div class="brand"><span class="dot"></span> Zocial Owner Console</div>
    <h1>Owner sign in</h1>
    <p class="sub">Restricted to the Zocial owner. Password plus a one-time authenticator code.</p>

    @if ($errors->any())
        <div class="alert">{{ $errors->first('credentials') }}</div>
    @endif

    <form method="POST" action="{{ route('admin.login.attempt') }}" autocomplete="on">
        @csrf
        <label for="email">Email</label>
        <input id="email" name="email" type="email" required autofocus value="{{ old('email') }}" autocomplete="username">
        <label for="password">Password</label>
        <input id="password" name="password" type="password" required autocomplete="current-password">
        <button type="submit">Sign in</button>
    </form>

    <p class="note">This portal is intentionally not indexed and not public. If you are the owner and need access,
    use the recovery commands on the server. Sessions expire after 30 minutes of inactivity.</p>
</div>
</body>
</html>
