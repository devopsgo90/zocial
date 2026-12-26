<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminSetting;
use App\Services\AdminRuntimeSettings;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * TASK-254 — the owner settings hub (ADM-13): dashboard refresh intervals,
 * the online-user timeout, advertisement limits, and the admin IP allowlist
 * are read through AdminRuntimeSettings and persisted to admin_settings, so
 * a saved change is live on the next request without a deploy. Password
 * change and 2FA management stay on their dedicated reauth-protected routes;
 * this page links to them. Every write is audited (settings.updated).
 */
class SettingsController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/Settings/General', [
            'title' => 'Settings',
            'settings' => AdminRuntimeSettings::all(),
            'routes' => [
                'password' => route('admin.settings.password'),
                'twoFactor' => route('admin.2fa.enroll'),
                'recoveryCodes' => route('admin.2fa.recovery-codes'),
                'moderation' => route('admin.moderation.settings'),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'poll_online' => ['required', 'integer', 'min:5', 'max:3600'],
            'poll_activity' => ['required', 'integer', 'min:5', 'max:3600'],
            'poll_charts' => ['required', 'integer', 'min:10', 'max:86400'],
            'online_timeout' => ['required', 'integer', 'min:15', 'max:86400'],
            'banner_max_mb' => ['required', 'numeric', 'min:0.05', 'max:100'],
            'video_max_mb' => ['required', 'numeric', 'min:0.05', 'max:500'],
            'video_max_seconds' => ['required', 'integer', 'min:1', 'max:600'],
            'total_quota_gb' => ['required', 'numeric', 'min:0.1', 'max:100'],
            'impression_dedupe_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'feed_every_n_posts' => ['required', 'integer', 'min:1', 'max:50'],
            'ip_allowlist' => ['nullable', 'string', 'max:2000'],
        ]);

        $owner = $request->attributes->get('owner', auth('owner')->user());

        AdminSetting::put(AdminRuntimeSettings::KEY_POLL, [
            'online' => $data['poll_online'],
            'activity' => $data['poll_activity'],
            'charts' => $data['poll_charts'],
        ]);

        AdminSetting::put(AdminRuntimeSettings::KEY_ONLINE_TIMEOUT, (int) $data['online_timeout']);

        AdminSetting::put(AdminRuntimeSettings::KEY_ADS, [
            'banner_max_bytes' => (int) round($data['banner_max_mb'] * 1024 * 1024),
            'video_max_bytes' => (int) round($data['video_max_mb'] * 1024 * 1024),
            'video_max_seconds' => (int) $data['video_max_seconds'],
            'total_quota_bytes' => (int) round($data['total_quota_gb'] * 1024 * 1024 * 1024),
            'impression_dedupe_seconds' => $data['impression_dedupe_minutes'] * 60,
            'feed_every_n_posts' => (int) $data['feed_every_n_posts'],
        ]);

        // Allowlist: one IP/CIDR per line (also comma-separated input). An
        // empty box disables the allowlist entirely (config default applies).
        $ips = preg_split('/[\r\n,;]+/', (string) ($data['ip_allowlist'] ?? '')) ?: [];
        $ips = array_values(array_unique(array_filter(array_map('trim', $ips), fn (string $ip): bool => $ip !== '')));

        foreach ($ips as $ip) {
            abort_unless(filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_IPV6) !== false, 422, "Invalid IP: {$ip}");
        }

        AdminSetting::put(AdminRuntimeSettings::KEY_IP_ALLOWLIST, $ips);

        AuditLogger::record('settings.updated', $owner, AdminSetting::class, null, [
            'groups' => ['poll', 'online_timeout', 'ads', 'ip_allowlist'],
            'values' => [
                'poll' => AdminRuntimeSettings::poll(),
                'online_timeout' => AdminRuntimeSettings::onlineTimeout(),
                'ads' => array_diff_key(AdminRuntimeSettings::ads(), array_flip(['allowed_image_mimes', 'allowed_video_mimes', 'allowed_video_codecs'])),
                'ip_allowlist_count' => count($ips),
            ],
        ]);

        return back()->with('success', 'Settings saved.');
    }
}
