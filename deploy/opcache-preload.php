<?php

declare(strict_types=1);

/*
 * TASK-158: OPcache preload for php-fpm (production).
 *
 * Loaded by opcache.preload — executes ONCE at fpm start; every class/file
 * required here is compiled and pinned into shared memory. Deploy flow:
 *
 *   php artisan config:cache route:cache view:cache event:cache
 *   sudo systemctl reload php8.5-fpm
 *
 * Keep this list small and stable: Laravel's bootstrap path + cached configs.
 * App/framework class files are bytecode-compiled (not executed) below.
 */

$root = dirname(__DIR__);

require_once $root.'/vendor/autoload.php';

foreach ([
    $root.'/bootstrap/cache/config.php',
    $root.'/bootstrap/cache/routes-v7.php',
    $root.'/bootstrap/cache/events.php',
] as $cached) {
    if (is_file($cached)) {
        require_once $cached;
    }
}

// Bytecode-warm the framework core + app classes (compile only, no execution).
foreach ([$root.'/vendor/laravel/framework/src', $root.'/app'] as $dir) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));

    foreach ($it as $file) {
        if ($file->isFile() && $file->getExtension() === 'php') {
            @opcache_compile_file($file->getRealPath());
        }
    }
}
