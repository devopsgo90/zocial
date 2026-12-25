<!DOCTYPE html>
<html lang="en" class="h-full">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />
        <meta name="csrf-token" content="{{ csrf_token() }}" />
        <meta name="robots" content="noindex, nofollow" />
        <title inertia>{{ config('app.name', 'Zocial') }} Owner Console</title>
        <link rel="icon" type="image/svg+xml" href="/favicon.svg" />
        @vite(['resources/css/admin.css', 'resources/js/admin.tsx'])
        @inertiaHead
    </head>
    <body class="h-full admin-console bg-surface font-sans text-ink antialiased">
        @inertia
    </body>
</html>
