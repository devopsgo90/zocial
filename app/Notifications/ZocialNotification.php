<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Notification;

/**
 * Base for all in-app (database-channel) notifications. Kept synchronous —
 * a DB insert is cheaper than a queue round-trip and avoids stale-model
 * rehydration when the subject row is cancelled/deleted meanwhile.
 *
 * Payload shape mirrors the AppNotification type on the frontend
 * (resources/js/Types/index.ts): kind, actor, subject, excerpt, url.
 */
abstract class ZocialNotification extends Notification
{
    /**
     * user_settings column that gates delivery ('' = always send).
     * Enforced centrally by App\Services\Notifier::to().
     */
    public string $pref = '';

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    protected function actorPayload(User $actor): array
    {
        return [
            'id' => $actor->id,
            'name' => $actor->name,
            'username' => $actor->username,
            'avatar_url' => $actor->avatar_path ? route('media.show', $actor->avatar_path) : null,
        ];
    }

    /** Actor id for self-notification guards; concrete classes set this. */
    public function actorId(): int
    {
        return 0;
    }

    /**
     * Debounce helper: true when the notifiable already has an UNREAD
     * notification of this type from the same actor for the same subject
     * within the last $minutes — callers skip sending in that case so
     * unlike/re-like spam never floods the bell.
     */
    public static function recentlySent(User $notifiable, User $actor, string $subjectType, int $subjectId, int $minutes = 60): bool
    {
        // JSON-path comparisons must bind as text on pgsql (->> yields text).
        return $notifiable->notifications()
            ->where('type', static::class)
            ->whereNull('read_at')
            ->where('created_at', '>=', now()->subMinutes($minutes))
            ->where('data->actor_id', (string) $actor->id)
            ->where('data->subject_type', $subjectType)
            ->where('data->subject_id', (string) $subjectId)
            ->exists();
    }
}
