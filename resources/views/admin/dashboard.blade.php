<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Zocial Owner Console</title>
    <style>
        :root { --purple: #7c3aed; --dark: #1e1b4b; }
        body { margin: 0; font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
               background: #f4f4f8; color: #181825; min-height: 100vh; display: flex; flex-direction: column; }
        header { display: flex; align-items: center; gap: 10px; padding: 16px 28px; background: #fff;
                border-bottom: 1px solid #e9e9f2; font-weight: 700; color: var(--dark); }
        .dot { width: 12px; height: 12px; border-radius: 50%; background: var(--purple); }
        main { flex: 1; display: flex; align-items: center; justify-content: center; padding: 32px; }
        .card { background: #fff; max-width: 480px; padding: 28px; border-radius: 16px; border: 1px solid #e9e9f2;
               box-shadow: 0 10px 40px rgba(30,27,75,.10); }
        h1 { font-size: 19px; margin: 0 0 8px; }
        p { color: #55556b; line-height: 1.55; font-size: 14.5px; }
        form { margin-top: 20px; }
        button { padding: 11px 20px; border: 0; border-radius: 10px; background: var(--purple); color: #fff;
                font-size: 14.5px; font-weight: 600; cursor: pointer; }
    </style>
</head>
<body>
<header><span class="dot"></span> Zocial Owner Console</header>
<main>
    <div class="card">
        <h1>Dashboard under construction</h1>
        <p>The full owner console (live monitoring, moderation center, advertisements, user management,
        analytics and settings) is being built. Sign-out is enabled now.</p>
        <form method="POST" action="{{ route('admin.logout') }}">
            @csrf
            <button type="submit">Sign out</button>
        </form>
    </div>
</main>
</body>
</html>
