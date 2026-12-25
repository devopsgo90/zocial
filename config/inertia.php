<?php

return [

    'ssr' => [
        'enabled' => (bool) env('INERTIA_SSR_ENABLED', false),
        'url' => env('INERTIA_SSR_URL', 'http://127.0.0.1:13714'),
        'bundle' => base_path('bootstrap/ssr/ssr.mjs'),
    ],

    'pages' => [
        'ensure_pages_exist' => true,
        'paths' => [
            resource_path('js/Pages'),
            // TASK-207: console pages (kept out of js/Pages so the user-site
            // entry's page glob never bundles them).
            resource_path('js/console/Pages'),
        ],
        'extensions' => [
            'tsx',
            'ts',
            'jsx',
            'js',
        ],
    ],

    'testing' => [
        'ensure_pages_exist' => true,
    ],

];
