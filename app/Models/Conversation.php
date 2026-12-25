<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['type', 'name', 'last_message_at'])]
class Conversation extends Model
{
    public const TYPE_PRIVATE = 'private';

    public const TYPE_GROUP = 'group';

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime'];
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'conversation_user')
            ->withPivot('last_read_at')
            ->withTimestamps();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->latest('created_at');
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(Message::class)->latestOfMany();
    }

    /** Find existing 1:1 conversation or create it. */
    public static function oneToOne(User $a, User $b): self
    {
        $existing = self::query()
            ->where('type', self::TYPE_PRIVATE)
            ->whereHas('members', fn ($q) => $q->where('user_id', $a->id))
            ->whereHas('members', fn ($q) => $q->where('user_id', $b->id))
            ->has('members', '=', 2)
            ->first();

        if ($existing) {
            return $existing;
        }

        $conversation = self::create(['type' => self::TYPE_PRIVATE]);
        $conversation->members()->attach([$a->id, $b->id], ['joined_at' => now()]);

        return $conversation;
    }

    public function unreadCountFor(User $user): int
    {
        $lastRead = $this->members()->whereKey($user->id)->first()?->pivot?->last_read_at;

        return $this->messages()
            ->where('sender_id', '!=', $user->id)
            ->when($lastRead, fn ($q) => $q->where('created_at', '>', $lastRead))
            ->whereNull('deleted_at')
            ->count();
    }
}
