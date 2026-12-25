<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Zocial Owner Console')</title>
    <style>
        :root { --purple: #7c3aed; --dark: #1e1b4b; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
               background: #f4f4f8; color: #181825; min-height: 100vh; display: flex; align-items: center; justify-content: center; }
        .card { background: #fff; width: 100%; max-width: 420px; margin: 24px; padding: 32px; border-radius: 16px;
                box-shadow: 0 10px 40px rgba(30,27,75,.12); border: 1px solid #e9e9f2; }
        .brand { display: flex; align-items: center; gap: 10px; font-weight: 700; color: var(--dark); font-size: 18px; }
        .dot { width: 12px; height: 12px; border-radius: 50%; background: var(--purple); }
        h1 { font-size: 20px; margin: 18px 0 4px; }
        .sub { color: #6b6b85; font-size: 14px; margin: 0 0 20px; line-height: 1.45; }
        label { display: block; font-size: 13px; font-weight: 600; margin: 14px 0 6px; }
        input[type=text], input[type=email], input[type=password] { width: 100%; padding: 11px 12px; border: 1px solid #d6d6e4;
               border-radius: 10px; font-size: 15px; background: #fbfbfe; }
        input:focus { outline: 2px solid var(--purple); border-color: transparent; }
        button { width: 100%; margin-top: 22px; padding: 12px; border: 0; border-radius: 10px; background: var(--purple);
                color: #fff; font-size: 15px; font-weight: 600; cursor: pointer; }
        button:hover { background: #6d28d9; }
        .alert { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; padding: 10px 12px;
                border-radius: 10px; font-size: 14px; margin-bottom: 4px; }
        .note { margin-top: 22px; font-size: 12px; color: #8b8ba3; line-height: 1.5; }
        .codes { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin: 16px 0 4px; }
        .codes code { background: #f4f4f8; border: 1px solid #e4e4ee; border-radius: 8px; padding: 10px;
                     font-size: 14px; display: block; text-align: center; letter-spacing: .5px; }
        .secret { word-break: break-all; font-size: 13px; background: #f4f4f8; border: 1px solid #e4e4ee;
                border-radius: 10px; padding: 12px; margin: 12px 0; }
        .qr { width: 240px; max-width: 100%; height: auto; border: 1px solid #e4e4ee; border-radius: 12px; background: #fff; }
        a { color: var(--purple); }
        .sep { margin: 18px 0 0; padding: 18px 0 0; border-top: 1px solid #ececf4; font-size: 13px; color: #6b6b85; }
        .sep form { margin-top: 12px; }
        .sep button { margin-top: 0; background: #fff; color: #991b1b; border: 1px solid #fecaca; }
        .small { font-size: 12px; color: #8b8ba3; margin-top: 8px; }
    </style>
</head>
<body>
<div class="card">
    @yield('content')
</div>
</body>
</html>
