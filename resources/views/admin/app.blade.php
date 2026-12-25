<!DOCTYPE html>
<html lang="en" class="h-full">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />
        <meta name="csrf-token" content="{{ csrf_token() }}" />
        <meta name="robots" content="noindex, nofollow" />
        <title inertia>{{ config('app.name', 'Zocial') }} Owner Console</title>
        <link rel="icon" type="image/svg+xml" href="/favicon.svg" />
        <link rel="preconnect" href="https://fonts.bunny.net" />
        <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800&display=swap" rel="stylesheet" />
        @vite(['resources/css/admin.css', 'resources/js/admin.tsx'])
        @inertiaHead
    </head>
    <body class="h-full admin-console bg-surface font-sans text-ink antialiased">
        @inertia
    </body>
</html>
