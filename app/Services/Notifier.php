<?php

namespace App\Services;

use App\Events\NotificationCreated;
use App\Models\User;
use App\Models\UserSettings;
use App\Notifications\ZocialNotification;
use Illuminate\Support\Facades\Cache;

/**
 * Single delivery funnel for every in-app notification (TASK-127).
 * Honours each recipient's user_settings toggles and broadcasts the
 * NotificationCreated event for the real-time counter (polling-safe:
 * dev uses the log/reverb driver, tests null).
 */
class Notifier
{
    public static function to(User $recipient, ZocialNotification $notification): void
    {
        if ($recipient->id === $notification->actorId()) {
            return; // never notify yourself
        }

        if ($notification->pref !== '') {
            $settings = UserSettings::forUser($recipient);
            if (! (bool) ($settings->{$notification->pref} ?? true)) {
                return;
            }
        }

        $recipient->notify($notification);

        // TASK-155: unread badge is stale the moment a notification lands.
        Cache::forget("zocial:badge:notif:{$recipient->id}");

        NotificationCreated::dispatch($recipient);
    }
}
