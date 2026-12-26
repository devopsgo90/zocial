<!DOCTYPE html>
<html lang="en" class="h-full">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />
        <meta name="csrf-token" content="{{ csrf_token() }}" />
        <meta name="robots" content="noindex, nofollow" />
        <script>
            // Pre-paint theme (mirrors resources/js/console/consoleUi.ts): apply
            // the stored console theme before CSS+React load so dark mode never
            // flashes light on first render.
            (function () {
                try {
                    var t = localStorage.getItem('zocial.admin.theme');
                    if (t !== 'light' && t !== 'dark') {
                        t = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
                    }
                    if (t === 'dark') document.documentElement.classList.add('dark');
                    document.documentElement.style.colorScheme = t;
                } catch (e) {}
            })();
        </script>
        <title inertia>{{ config('app.name', 'Zocial') }} Owner Console</title>
        <link rel="icon" type="image/svg+xml" href="/favicon.svg" />
        @vite(['resources/css/admin.css', 'resources/js/admin.tsx'])
        @inertiaHead
    </head>
    <body class="h-full admin-console bg-surface font-sans text-ink antialiased">
        @inertia
    </body>
</html>
