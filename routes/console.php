<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// TASK-155: cache hit-rate tracking (CacheHit/CacheMissed listeners in AppServiceProvider).
Artisan::command('zocial:cache-stats', function () {
    $hits = (int) Cache::get('zocial:cache:hits', 0);
    $misses = (int) Cache::get('zocial:cache:misses', 0);
    $total = $hits + $misses;

    $this->info("zocial cache — hits: {$hits}, misses: {$misses}, hit rate: ".($total ? round($hits / $total * 100, 1) : 0).'%');
})->purpose('Show Redis-backed zocial:* cache hit/miss counters');

/*
|--------------------------------------------------------------------------
| TASK-177: scheduled maintenance (run via * * * * * schedule:run)
|--------------------------------------------------------------------------
*/
use Illuminate\Support\Facades\Schedule;

// AUTH-07: permanent purge after the 30-day account-deletion grace period.
Schedule::command('zocial:purge-deleted')->dailyAt('03:30')->withoutOverlapping();

// Keep the failed_jobs table bounded to two weeks.
Schedule::command('queue:prune-failed --hours=336')->weekly()->sundays()->withoutOverlapping();

// TASK-212: live metric history. The sampler writes one 1m row per minute;
// the rollup archives anything older than the 90-day retention window into
// 1h rows. Both are idempotent per bucket.
Schedule::command('zocial:metrics:sample')->everyMinute()->withoutOverlapping();
Schedule::command('zocial:metrics:rollup')->hourly()->withoutOverlapping();

// TASK-229: fail-closed sweep for media moderation the queue never reached.
Schedule::command('zocial:moderation:sweep')->everyMinute()->withoutOverlapping();

