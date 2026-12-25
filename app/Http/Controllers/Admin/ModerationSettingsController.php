<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminSetting;
use App\Services\AuditLogger;
use App\Services\Moderation\Category;
use App\Services\Moderation\ModerationSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * TASK-233: thresholds, per-category policy, custom terms and the hold-all
 * media switch. Server-validated; changes are audited. The external adapter
 * stays read-only here (D5) and cannot be enabled from this screen.
 */
class ModerationSettingsController extends Controller
{
    public function index(): Response
    {
        $settings = ModerationSettings::load();

        return Inertia::render('Admin/Moderation/Settings', [
            'title' => 'Moderation settings',
            'settings' => $settings->toArray(),
            'categories' => array_map(fn (Category $category) => [
                'value' => $category->value,
                'label' => $category->label(),
            ], Category::cases()),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'thresholds' => ['required', 'array'],
            'thresholds.*' => ['numeric', 'min:0', 'max:1'],
            'enabled_categories' => ['required', 'array'],
            'enabled_categories.*' => ['string'],
            'hold_all_media' => ['required', 'boolean'],
            'pending_stale_seconds' => ['required', 'integer', 'min:60', 'max:86400'],
            'blocked_domains' => ['nullable', 'string'],
            'custom_terms' => ['nullable', 'string'],
            'video_frame_interval' => ['required', 'integer', 'min:1', 'max:60'],
            'video_max_frames' => ['required', 'integer', 'min:1', 'max:30'],
        ]);

        $defaults = ModerationSettings::load()->thresholds;

        $thresholds = [];
        foreach ($defaults as $category => $default) {
            $thresholds[$category] = isset($data['thresholds'][$category])
                ? (float) $data['thresholds'][$category]
                : (float) $default;
        }

        $enabled = array_values(array_intersect($data['enabled_categories'], array_keys($thresholds)));
        if ($enabled === []) {
            $enabled = array_keys($thresholds);
        }

        $writes = [
            'moderation_thresholds' => $thresholds,
            'moderation_enabled_categories' => $enabled,
            'moderation_hold_all_media' => (bool) $data['hold_all_media'],
            'moderation_pending_stale_seconds' => (int) $data['pending_stale_seconds'],
            'moderation_blocked_domains' => array_values(array_unique(
                array_map('strtolower', $this->listValue($data['blocked_domains'] ?? '')),
            )),
            'moderation_custom_terms' => array_slice($this->listValue($data['custom_terms'] ?? ''), 0, 200),
            'moderation_video_frame_interval' => (int) $data['video_frame_interval'],
            'moderation_video_max_frames' => (int) $data['video_max_frames'],
        ];

        foreach ($writes as $key => $value) {
            AdminSetting::put($key, $value);
        }

        AuditLogger::record(
            'moderation.settings.update',
            auth('owner')->user(),
            'admin_settings',
            null,
            ['keys' => array_keys($writes)],
        );

        return back()->with('success', 'Moderation settings saved.');
    }

    /**
     * Settings pages are textareas (one entry per line, commas accepted).
     *
     * @return list<string>
     */
    private function listValue(?string $value): array
    {
        $parts = preg_split('/\r?\n|[,;]/', (string) $value, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_filter($parts, fn (string $part): bool => trim($part) !== ''));
    }
}
