<?php

use App\Http\Controllers\CommentController;
use App\Http\Controllers\CommentLikeController;
use App\Http\Controllers\FollowController;
use App\Http\Controllers\FriendController;
use App\Http\Controllers\ExploreController;
use App\Http\Controllers\FriendRequestController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\GroupPostController;
use App\Http\Controllers\TrendingController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SettingsController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/*
|--------------------------------------------------------------------------
| Guest landing & authenticated feed
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route('feed');
    }

    return Inertia::render('Welcome');
})->name('home');

// TASK-183: monitoring probe (public, boolean-only payload).
Route::get('/health', \App\Http\Controllers\HealthController::class)->name('health');

// Framework liveness path — deliberately UNNAMED so EnforceHostBoundary
// (admin route names only) never serves it on the admin host (TASK-258).
Route::get('/up', fn () => new \Illuminate\Http\Response('OK', 200, ['Content-Type' => 'text/plain']));

Route::middleware(['auth', ...(config('app.require_email_verification') ? ['verified'] : [])])->group(function () {
    Route::get('/feed', [App\Http\Controllers\PostController::class, 'index'])->name('feed');
    Route::post('/posts', [App\Http\Controllers\PostController::class, 'store'])
        ->name('posts.store')->middleware('throttle:posts');
    Route::patch('/posts/{post}', [App\Http\Controllers\PostController::class, 'update'])->name('posts.update');
    Route::delete('/posts/{post}', [App\Http\Controllers\PostController::class, 'destroy'])->name('posts.destroy');
    Route::post('/posts/{post}/like', [App\Http\Controllers\PostLikeController::class, 'store'])->name('posts.like');
    // TASK-283: "who liked" lists behind the heart/love button.
    Route::get('/posts/{post}/likes', [App\Http\Controllers\PostLikeController::class, 'index'])
        ->name('posts.likes');
    Route::get('/comments/{comment}/likes', [App\Http\Controllers\CommentLikeListController::class, 'index'])
        ->name('comments.likes');

    // TASK-276..278 (S2): events. Static /events/create before the {event}
    // (slug) wildcard, matching the ads/posts convention.
    Route::get('/events', [App\Http\Controllers\EventController::class, 'index'])->name('events.index');
    Route::get('/events/create', [App\Http\Controllers\EventController::class, 'create'])->name('events.create');
    Route::post('/events', [App\Http\Controllers\EventController::class, 'store'])->name('events.store');
    Route::get('/events/{event}', [App\Http\Controllers\EventController::class, 'show'])->name('events.show');
    Route::get('/events/{event}/edit', [App\Http\Controllers\EventController::class, 'edit'])->name('events.edit');
    Route::patch('/events/{event}', [App\Http\Controllers\EventController::class, 'update'])->name('events.update');
    Route::delete('/events/{event}', [App\Http\Controllers\EventController::class, 'destroy'])->name('events.destroy');
    Route::post('/events/{event}/rsvp', [App\Http\Controllers\EventController::class, 'rsvp'])->name('events.rsvp');

    // TASK-271/272/273 (S1): bookmarks + history pages.
    Route::post('/posts/{post}/save', [App\Http\Controllers\PostSaveController::class, 'store'])->name('posts.save');
    Route::get('/saved', [App\Http\Controllers\SavedPostController::class, 'index'])->name('saved.index');
    Route::get('/recent', [App\Http\Controllers\RecentPostController::class, 'index'])->name('recent.index');

    // TASK-243: user-site ad endpoints. Static /ads/serve comes first so the
    // {advertisement} wildcard never shadows it.
    Route::get('/ads/serve', [App\Http\Controllers\Ads\AdServeController::class, 'serve'])->name('ads.serve');
    Route::get('/ads/{advertisement}/media', [App\Http\Controllers\Ads\AdServeController::class, 'media'])->name('ads.media');

    // TASK-241: ad tracking endpoints (plan B.6). GET beacons by design —
    // same-origin counter increments, deduped per viewer for 30 min and
    // throttled; they never mutate user data, so no CSRF surface.
    Route::get('/ads/{advertisement}/impression', [App\Http\Controllers\Ads\AdTrackingController::class, 'impression'])
        ->middleware('throttle:ads-impression')->name('ads.impression');
    Route::get('/ads/{advertisement}/click', [App\Http\Controllers\Ads\AdTrackingController::class, 'click'])
        ->middleware('throttle:ads-click')->name('ads.click');
    Route::post('/posts/{post}/share', [App\Http\Controllers\PostShareController::class, 'store'])->name('posts.share');

    /* Phase 8 — friends, followers, comments */
    Route::get('/friends', [FriendController::class, 'index'])->name('friends.index');
    Route::get('/friend-requests', [FriendController::class, 'requests'])->name('friend-requests.index');
    Route::get('/suggestions', [FriendController::class, 'suggestions'])->name('friends.suggestions');
    Route::post('/friends/requests', [FriendRequestController::class, 'store'])
        ->name('friend-requests.store')->middleware('throttle:social');
    Route::patch('/friends/requests/{friendship}', [FriendRequestController::class, 'update'])
        ->name('friend-requests.update')->middleware('throttle:social');
    Route::delete('/friends/requests/{friendship}', [FriendRequestController::class, 'destroy'])
        ->name('friend-requests.destroy')->middleware('throttle:social');
    Route::delete('/friends/{user}', [FriendController::class, 'destroy'])->name('friends.destroy');
    Route::post('/users/{user}/follow', [FollowController::class, 'store'])
        ->name('users.follow')->middleware('throttle:social');
    Route::delete('/users/{user}/follow', [FollowController::class, 'destroy'])->name('users.unfollow');
    Route::post('/posts/{post}/comments', [CommentController::class, 'store'])
        ->name('comments.store')->middleware('throttle:comments');
    Route::patch('/comments/{comment}', [CommentController::class, 'update'])->name('comments.update');
    Route::delete('/comments/{comment}', [CommentController::class, 'destroy'])->name('comments.destroy');
    Route::post('/comments/{comment}/like', [CommentLikeController::class, 'store'])->name('comments.like');
    Route::get('/search', [SearchController::class, 'index'])->name('search.index');
    Route::get('/search/suggest', [SearchController::class, 'suggest'])->name('search.suggest');

    /* Phase 9 — messaging & notifications */
    Route::get('/messages', [MessageController::class, 'index'])->name('messages.index');
    Route::get('/messages/search', [MessageController::class, 'search'])->name('messages.search');
    Route::get('/messages/new/{user:username}', [MessageController::class, 'compose'])->name('messages.compose');
    Route::post('/messages/conversations', [MessageController::class, 'start'])
        ->name('conversations.store')->middleware('throttle:social');
    Route::post('/messages/{conversation}', [MessageController::class, 'store'])
        ->name('messages.store')->middleware('throttle:messages');
    Route::get('/messages/{conversation}', [MessageController::class, 'show'])->name('messages.show');
    Route::get('/messages/{conversation}/history', [MessageController::class, 'history'])->name('messages.history');
    Route::patch('/messages/{conversation}/read', [MessageController::class, 'read'])->name('messages.read');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/count', [NotificationController::class, 'count'])->name('notifications.count');
    Route::patch('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.readAll');
    Route::patch('/notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');

    /* Phase 10 — groups & discovery (TASK-133..145) */
    Route::get('/groups', [GroupController::class, 'index'])->name('groups.index');
    Route::get('/groups/create', [GroupController::class, 'create'])->name('groups.create');
    Route::post('/groups', [GroupController::class, 'store'])->name('groups.store')->middleware('throttle:social');
    Route::get('/g/{group}', [GroupController::class, 'show'])->name('groups.show');
    Route::get('/g/{group}/edit', [GroupController::class, 'edit'])->name('groups.edit');
    Route::patch('/g/{group}', [GroupController::class, 'update'])->name('groups.update');
    Route::delete('/g/{group}', [GroupController::class, 'destroy'])->name('groups.destroy');
    Route::get('/g/{group}/members', [GroupController::class, 'members'])->name('groups.members');
    Route::post('/g/{group}/join', [GroupController::class, 'join'])->name('groups.join')->middleware('throttle:social');
    Route::delete('/g/{group}/leave', [GroupController::class, 'leave'])->name('groups.leave');
    Route::post('/g/{group}/invite', [GroupController::class, 'invite'])->name('groups.invite')->middleware('throttle:social');
    Route::post('/g/{group}/transfer', [GroupController::class, 'transfer'])->name('groups.transfer');
    Route::patch('/g/{group}/members/{user}', [GroupController::class, 'updateMember'])->name('groups.members.update');
    Route::delete('/g/{group}/members/{user}', [GroupController::class, 'removeMember'])->name('groups.members.destroy');
    Route::post('/g/{group}/posts', [GroupPostController::class, 'store'])->name('group-posts.store')->middleware('throttle:posts');

    Route::get('/trending', [TrendingController::class, 'index'])->name('trending.index');
    Route::get('/explore', ExploreController::class)->name('explore');
});

Route::middleware('auth')->group(function () {
    Route::get('/posts/{post}', [App\Http\Controllers\PostController::class, 'show'])->name('posts.show');
});

/*
|--------------------------------------------------------------------------
| Authentication (guest)
|--------------------------------------------------------------------------
*/

Route::middleware('guest')->group(function () {
    Route::get('/auth/login', fn (): Response => Inertia::render('Auth/Login'))->name('auth.login');
    Route::post('/auth/login', [AuthenticatedSessionController::class, 'store'])
        ->name('auth.login.attempt')->middleware('throttle:login');

    Route::get('/auth/register', fn (): Response => Inertia::render('Auth/Register'))->name('auth.register.form');
    Route::post('/auth/register', [RegisteredUserController::class, 'store'])
        ->name('auth.register')->middleware('throttle:register');

    Route::get('/auth/forgot-password', [PasswordResetLinkController::class, 'create'])->name('auth.password.request');
    Route::post('/auth/forgot-password', [PasswordResetLinkController::class, 'store'])
        ->name('auth.password.email')->middleware('throttle:reset');

    Route::get('/auth/reset-password/{token}', [NewPasswordController::class, 'create'])->name('auth.password.reset');
    Route::post('/auth/reset-password', [NewPasswordController::class, 'store'])
        ->name('auth.password.update')->middleware('throttle:reset');
});

/*
|--------------------------------------------------------------------------
| Authentication (authenticated)
|--------------------------------------------------------------------------
*/

Route::middleware('auth')->group(function () {
    Route::post('/auth/logout', [AuthenticatedSessionController::class, 'destroy'])->name('auth.logout');

    // email verification (framework names: verification.notice / .verify / .send)
    Route::get('/auth/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::post('/auth/email/verification-notification', [EmailVerificationController::class, 'resend'])
        ->middleware(['throttle:6,1'])->name('verification.send');
    Route::get('/auth/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1'])->name('verification.verify');

    // profile (self)
    Route::get('/settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/settings/profile', [ProfileController::class, 'update'])->name('profile.update');

    // settings
    Route::get('/settings/account', [SettingsController::class, 'account'])->name('settings.account');
    Route::patch('/settings/account', [SettingsController::class, 'updateAccount'])->name('settings.account.update');
    Route::patch('/settings/password', [SettingsController::class, 'updatePassword'])->name('settings.password.update');
    Route::patch('/settings/privacy', [SettingsController::class, 'updatePrivacy'])->name('settings.privacy.update');
    Route::patch('/settings/notifications', [SettingsController::class, 'updateNotifications'])->name('settings.notifications.update');
    Route::post('/settings/deactivate', [SettingsController::class, 'deactivate'])->name('settings.deactivate');

    // private media stream (uuid names, immutable cache)
    Route::get('/media/{path}', [MediaController::class, 'show'])
        ->where('path', '(?:avatars|covers|posts|groups)/.+')
        ->name('media.show');

    // public profiles
    Route::get('/u/{user:username}', [ProfileController::class, 'show'])->name('profile.show');
    Route::get('/u/{user:username}/friends', [ProfileController::class, 'connections'])->name('users.friends');
    Route::get('/u/{user:username}/followers', [ProfileController::class, 'connections'])
        ->defaults('tab', 'followers')->name('users.followers');
    Route::get('/u/{user:username}/following', [ProfileController::class, 'connections'])
        ->defaults('tab', 'following')->name('users.following');
});
