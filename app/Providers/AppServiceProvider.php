<?php

namespace App\Providers;

use App\Http\Middleware\EnsureOwner;
use App\Models\Conversation;
use App\Models\OwnerAccount;
use App\Policies\MessagePolicy;
use App\Services\Moderation\ExternalProvider;
use App\Services\Moderation\ImageProvider;
use App\Services\Moderation\LinkAnalyzer;
use App\Services\Moderation\LocalTextProvider;
use App\Services\Moderation\ModerationPipeline;
use App\Services\Moderation\SpamAnalyzer;
use App\Services\Moderation\TextAnalyzer;
use App\Services\Moderation\VideoFrameSampler;
use App\Services\Moderation\VideoProvider;
use Illuminate\Cache\Events\CacheHit;
use Illuminate\Cache\Events\CacheMissed;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // TASK-224/226/228: the moderation pipeline is a singleton so the
        // queue and the request path share one provider set. Settings are
        // read per analysis, so owner edits apply without a restart.
        $this->app->singleton(ModerationPipeline::class, function (): ModerationPipeline {
            $text = new LocalTextProvider(new TextAnalyzer, new LinkAnalyzer, new SpamAnalyzer);
            $image = new ImageProvider;

            return new ModerationPipeline([
                $text,
                $image,
                new VideoProvider($image, VideoFrameSampler::make()),
                new ExternalProvider,
            ]);
        });
    }

    public function boot(): void
    {
        if ($this->app->environment('production') && config('app.force_https')) {
            URL::forceScheme('https');
        }

        // TASK-151: non-standard policy name (Conversation is the model behind DM threads).
        Gate::policy(Conversation::class, MessagePolicy::class);

        // TASK-154: expose N+1 lazy-loading instead of hiding it (debugbar-era guard).
        if ($this->app->environment('local', 'testing')) {
            Model::preventLazyLoading();
        }

        // TASK-155: cache hit-rate tracking (counters read via `php artisan zocial:cache-stats`).
        Event::listen(function (CacheHit $event) {
            if (str_starts_with($event->key, 'zocial:')) {
                Cache::increment('zocial:cache:hits');
            }
        });
        Event::listen(function (CacheMissed $event) {
            if (str_starts_with($event->key, 'zocial:')) {
                Cache::increment('zocial:cache:misses');
            }
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = mb_strtolower((string) $request->input('email')).'|'.$request->ip();

            return [
                Limit::perMinute(5)->by($throttleKey),
                Limit::perMinute(5)->by($request->ip()),
            ];
        });

        // TASK-149: register 3/min per IP (hourly cap kept from Phase 6).
        RateLimiter::for('register', fn (Request $request) => [
            Limit::perMinute(3)->by($request->ip()),
            Limit::perHour(10)->by($request->ip()),
        ]);

        // TASK-149: password reset 3/min.
        RateLimiter::for('reset', fn (Request $request) => [
            Limit::perMinute(3)->by($request->ip()),
            Limit::perMinute(6)->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip()),
        ]);

        // TASK-149: post creation 10/min per user (covers profile + group posts).
        RateLimiter::for('posts', fn (Request $request) => Limit::perMinute(10)->by($request->user()?->id ?: $request->ip()));

        // TASK-149: message send 30/min per user.
        RateLimiter::for('messages', fn (Request $request) => Limit::perMinute(30)->by($request->user()?->id ?: $request->ip()));

        // TASK-149: JSON/API surface (Sanctum broadcast endpoints) 60/min.
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)->by($request->user()?->id ?: $request->ip()));

        // Phase 8: social write endpoints
        RateLimiter::for('social', fn (Request $request) => Limit::perMinute(30)->by($request->user()?->id ?: $request->ip()));

        RateLimiter::for('comments', fn (Request $request) => Limit::perMinute(10)->by($request->user()?->id ?: $request->ip()));

        // TASK-241: ad tracking beacons. Generous enough for infinite scroll
        // (one impression per visible ad card), low enough that a scripted
        // viewer cannot pump the counters; the 30-min dedupe is the real
        // guard, throttling covers ad-flooding across many ads.
        RateLimiter::for('ads-impression', fn (Request $request) => Limit::perMinute(60)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('ads-click', fn (Request $request) => Limit::perMinute(30)->by($request->user()?->id ?: $request->ip()));

        // ADMIN-07: owner login 5/min per email+IP and per IP, plus a
        // 10-per-15-min per-account password lock (OwnerSessionController).
        RateLimiter::for('admin-login', fn (Request $request) => [
            Limit::perMinute(5)->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute(5)->by($request->ip()),
        ]);

        // TASK-205: owner gates share EnsureOwner::sessionValid() with the
        // HTTP middleware stack — same idle/absolute/2FA rules, no drift.
        // Gate passes the authenticated user as the first closure argument,
        // so the closures take no parameters and read the current request
        // from the container (works for Gate::allows() and HTTP contexts).
        Gate::define('owner.access', function (): bool {
            $owner = Auth::guard('owner')->user();

            return $owner instanceof OwnerAccount
                && EnsureOwner::sessionValid(request(), $owner);
        });

        Gate::define('owner.2fa.manage', function (): bool {
            // Sensitive 2FA administration: baseline session validity is the
            // same gate; endpoints add per-action re-verification (e.g. a
            // current TOTP code for regeneration) on top.
            $owner = Auth::guard('owner')->user();

            return $owner instanceof OwnerAccount
                && EnsureOwner::sessionValid(request(), $owner);
        });
    }
}
