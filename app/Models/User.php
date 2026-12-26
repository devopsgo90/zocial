<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\HasApiTokens;

#[Fillable([
    'name', 'username', 'email', 'password', 'bio', 'location', 'website',
    'birth_date', 'gender', 'avatar_path', 'cover_photo_path', 'is_active', 'last_seen_at',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'birth_date' => 'date',
            'is_active' => 'boolean',
            'last_seen_at' => 'datetime',
            'suspended_at' => 'datetime',
        ];
    }

    /* ---------- suspension (TASK-247, plan B.7) ---------- */

    /**
     * Suspension is an owner action; it is orthogonal to self-deactivation
     * (SoftDeletes) and never derived from is_active. Set only through
     * suspend()/reactivate() so the two columns cannot drift apart.
     */
    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    public function suspend(string $reason): void
    {
        $this->forceFill([
            'suspended_at' => now(),
            'suspension_reason' => $reason,
        ])->save();
    }

    public function reactivate(): void
    {
        $this->forceFill([
            'suspended_at' => null,
            'suspension_reason' => null,
        ])->save();
    }

    /* ---------- profile ---------- */

    public function settings(): HasOne
    {
        return $this->hasOne(UserSettings::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class)->whereNull('group_id');
    }

    public function scopeAlwaysVisible(Builder $query): Builder
    {
        return $query->whereIn('username', config('social.always_visible_usernames', []));
    }

    public function isAlwaysVisible(): bool
    {
        return in_array($this->username, config('social.always_visible_usernames', []), true);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function likes(): HasMany
    {
        return $this->hasMany(Like::class);
    }

    /* ---------- friendships ---------- */

    public function sentFriendRequests(): HasMany
    {
        return $this->hasMany(Friendship::class, 'sender_id');
    }

    public function receivedFriendRequests(): HasMany
    {
        return $this->hasMany(Friendship::class, 'receiver_id');
    }

    public function friends(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'friendships', 'sender_id', 'receiver_id')
            ->wherePivot('status', Friendship::STATUS_ACCEPTED)
            ->withPivot('accepted_at')
            ->withTimestamps();
    }

    public function isFriendsWith(User $user): bool
    {
        return Friendship::query()
            ->where('status', Friendship::STATUS_ACCEPTED)
            ->where(function ($q) use ($user) {
                $q->where(fn ($w) => $w->where('sender_id', $this->id)->where('receiver_id', $user->id))
                    ->orWhere(fn ($w) => $w->where('sender_id', $user->id)->where('receiver_id', $this->id));
            })->exists();
    }

    /** Friend ids (both directions) — used by feed visibility. */
    public function friendIds(): array
    {
        // TASK-155: hot list — cached 5 min; FriendService flushes on every graph change.
        return Cache::remember("zocial:friends:{$this->id}", 300, fn () => Friendship::query()
            ->where('status', Friendship::STATUS_ACCEPTED)
            ->where(fn ($q) => $q->where('sender_id', $this->id)->orWhere('receiver_id', $this->id))
            ->get(['sender_id', 'receiver_id'])
            ->map(fn (Friendship $f) => $f->sender_id === $this->id ? $f->receiver_id : $f->sender_id)
            ->unique()
            ->values()
            ->all()
        );
    }

    /* ---------- following ---------- */

    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'followers', 'following_id', 'follower_id')
            ->withTimestamps();
    }

    public function following(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'followers', 'follower_id', 'following_id')
            ->withTimestamps();
    }

    /* ---------- groups ---------- */

    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class, 'group_members')
            ->withPivot(['role', 'status'])
            ->wherePivot('status', 'approved')
            ->withTimestamps();
    }

    /* ---------- messaging ---------- */

    public function conversations(): BelongsToMany
    {
        return $this->belongsToMany(Conversation::class, 'conversation_user')
            ->withPivot('last_read_at')
            ->withTimestamps();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'sender_id');
    }

    /* ---------- blocking ---------- */

    public function blockedUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'blocked_users', 'blocker_id', 'blocked_id')
            ->withTimestamps();
    }

    public function hasBlocked(User $user): bool
    {
        return $this->blockedUsers()->whereKey($user->id)->exists();
    }

    /* ---------- scopes / helpers ---------- */

    public static function findByUsername(string $username): ?self
    {
        return static::where('username', $username)->first();
    }

    public function getRouteKeyName(): string
    {
        return 'username';
    }

    public function getAvatarUrlAttribute(): ?string
    {
        return $this->avatar_path ? route('media.show', ['path' => $this->avatar_path]) : null;
    }

    /** TASK-124: online = active within the last 5 minutes. */
    public function getIsOnlineAttribute(): bool
    {
        return $this->last_seen_at !== null && $this->last_seen_at->greaterThan(now()->subMinutes(5));
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }
}
