<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['sender_id', 'receiver_id', 'status', 'accepted_at'])]
class Friendship extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_REJECTED = 'rejected';

    protected function casts(): array
    {
        return ['accepted_at' => 'datetime'];
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'receiver_id');
    }

    /** Pending request between two users in either direction. */
    public static function pendingBetween(User $a, User $b): ?self
    {
        return static::query()->where('status', self::STATUS_PENDING)
            ->where(fn ($q) => $q
                ->where(fn ($w) => $w->where('sender_id', $a->id)->where('receiver_id', $b->id))
                ->orWhere(fn ($w) => $w->where('sender_id', $b->id)->where('receiver_id', $a->id)))
            ->first();
    }

    public static function accept(int $senderId, int $receiverId): void
    {
        static::query()
            ->where('sender_id', $senderId)->where('receiver_id', $receiverId)
            ->update(['status' => self::STATUS_ACCEPTED, 'accepted_at' => now()]);
    }

    public static function remove(User $a, User $b): void
    {
        static::query()->where(fn ($q) => $q
            ->where(fn ($w) => $w->where('sender_id', $a->id)->where('receiver_id', $b->id))
            ->orWhere(fn ($w) => $w->where('sender_id', $b->id)->where('receiver_id', $a->id)))
            ->delete();
    }
}
