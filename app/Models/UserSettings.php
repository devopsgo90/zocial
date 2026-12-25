<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id', 'privacy_default', 'profile_visibility', 'show_friend_list',
    'notify_friend_requests', 'notify_likes', 'notify_comments', 'notify_shares',
    'notify_messages', 'notification_prefs', 'theme', 'language',
])]
class UserSettings extends Model
{
    protected function casts(): array
    {
        return [
            'show_friend_list' => 'boolean',
            'notify_friend_requests' => 'boolean',
            'notify_likes' => 'boolean',
            'notify_comments' => 'boolean',
            'notify_shares' => 'boolean',
            'notify_messages' => 'boolean',
            'notification_prefs' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function forUser(User $user): self
    {
        return self::firstOrCreate(['user_id' => $user->id]);
    }
}
