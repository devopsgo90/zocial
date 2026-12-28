<?php

/**
 * Owner Admin Portal configuration (docs/admin-portal-plan.md B.3-B.6).
 *
 * These are code defaults. Anything the owner changes at runtime lives in
 * the admin_settings table and is read through AdminSettings::get() with the
 * matching default from this file.
 */
return [

    // Host boundary (ADM-06): admin routes answer only on this hostname.
    'domain' => env('ADMIN_DOMAIN', 'admin.zocial.live'),

    // Session policy (ADM-08).
    'idle_timeout' => (int) env('ADMIN_IDLE_TIMEOUT', 1800),      // 30 min
    'absolute_lifetime' => (int) env('ADMIN_ABSOLUTE_LIFETIME', 43200), // 12 h

    // TASK-208: password re-authentication window for sensitive actions
    // (2FA reset, recovery-code regeneration). Confirmation counts for this
    // many seconds; after that the action demands the password again.
    'password_reauth_window' => (int) env('ADMIN_PASSWORD_REAUTH_WINDOW', 600), // 10 min

    // Optional IP allowlist (ADM-12) — disabled unless non-empty.
    // Loopback is always implicitly allowed so probes on the box keep working
    // while the allowlist is active.
    'ip_allowlist' => array_values(array_filter(
        explode(',', (string) env('ADMIN_IP_ALLOWLIST', ''))
    )),

    // Live monitoring refresh cadence, seconds (MON-07, SYS-03).
    'poll' => [
        'online' => (int) env('ADMIN_POLL_ONLINE', 10),
        'activity' => (int) env('ADMIN_POLL_ACTIVITY', 15),
        'charts' => (int) env('ADMIN_POLL_CHARTS', 60),
    ],

    // Online-user definition (MON-05).
    'online_timeout' => (int) env('ADMIN_ONLINE_TIMEOUT', 120),

    // Presence registry key in Redis (A3).
    'presence_key' => 'zocial:presence',

    // Advertisement defaults (ADS-04).
    'ads' => [
        'banner_max_bytes' => 5 * 1024 * 1024,
        'video_max_bytes' => 50 * 1024 * 1024,
        'video_max_seconds' => 60,
        'total_quota_bytes' => 5 * 1024 * 1024 * 1024,
        'impression_dedupe_seconds' => 1800,
        'feed_every_n_posts' => 8,
        'allowed_image_mimes' => ['image/jpeg', 'image/png', 'image/webp'],
        'allowed_video_mimes' => ['video/mp4', 'video/webm'],
        'allowed_video_codecs' => ['h264', 'hevc', 'vp9', 'vp8', 'av1'],
    ],

    // Moderation defaults (MOD-05, MOD-08, MOD-15).
    'moderation' => [
        // Per-category score needed to flag; absent category = disabled.
        'thresholds' => [
            'sexual' => 0.60,
            'nudity' => 0.60,
            'violence' => 0.70,
            'gambling' => 0.70,
            'hate' => 0.65,
            'harassment' => 0.65,
            'threats' => 0.65,
            'spam' => 0.60,
            'dangerous' => 0.70,
            'custom' => 0.65,
        ],
        'enabled_categories' => [
            'sexual', 'nudity', 'violence', 'gambling', 'hate', 'harassment',
            'threats', 'spam', 'dangerous', 'custom',
        ],
        'hold_all_media' => false,           // (c) of decision D4 as fallback
        'pending_stale_seconds' => 600,      // fail-closed sweep (MOD-08)
        // Owner policy: video posts from these accounts skip automated moderation.
        'bypass_video_usernames' => ['videohype'],
        'external_provider' => 'none',       // off unless owner enables it (D5)
        'video_frame_interval' => 3,
        'video_max_frames' => 12,
    ],
];
