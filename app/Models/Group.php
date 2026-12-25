<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

#[Fillable(['name', 'slug', 'description', 'avatar_path', 'cover_photo_path', 'privacy', 'category', 'creator_id', 'members_count'])]
class Group extends Model
{
    use HasFactory, SoftDeletes;

    public const PRIVACY_PUBLIC = 'public';

    public const PRIVACY_PRIVATE = 'private';

    /** TASK-140: fixed category vocabulary for the discovery filter. */
    public const CATEGORIES = [
        'technology', 'gaming', 'sports', 'music', 'travel', 'food',
        'education', 'art', 'health', 'science', 'humor', 'other',
    ];

    public const ROLE_OWNER = 'owner';

    public const ROLE_ADMIN = 'admin';

    public const ROLE_MODERATOR = 'moderator';

    public const ROLE_MEMBER = 'member';

    public const ADMIN_ROLES = [self::ROLE_OWNER, self::ROLE_ADMIN];

    protected static function booted(): void
    {
        static::creating(function (self $group): void {
            if (! $group->slug) {
                $group->slug = self::makeSlug($group->name);
            }
        });
    }

    public static function makeSlug(string $name): string
    {
        $base = Str::slug($name);
        $slug = $base;
        $i = 1;
        while (static::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.++$i;
        }

        return $slug;
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'group_members')
            ->withPivot(['role', 'status', 'joined_at'])
            ->wherePivot('status', 'approved')
            ->withTimestamps();
    }

    public function pendingMembers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'group_members')
            ->withPivot(['role', 'status'])
            ->wherePivot('status', 'pending')
            ->withTimestamps();
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function membershipFor(User $user): ?Pivot
    {
        return $this->members()->whereKey($user->id)->first()?->pivot;
    }

    public function isAdmin(User $user): bool
    {
        $pivot = $this->membershipFor($user);

        return $pivot !== null && in_array($pivot->role, self::ADMIN_ROLES, true);
    }

    /** Every accepted member with an owner/admin role (TASK-133). */
    public function admins(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'group_members')
            ->withPivot(['role', 'status', 'joined_at'])
            ->wherePivot('status', 'approved')
            ->whereIn('group_members.role', self::ADMIN_ROLES)
            ->withTimestamps();
    }

    /** Raw membership rows incl. pending requests (admin panel). */
    public function memberships(): HasMany
    {
        return $this->hasMany(GroupMember::class);
    }

    public function roleFor(User $user): ?string
    {
        return $this->memberships()->where('user_id', $user->id)->where('status', 'approved')->first()?->role;
    }

    public function isMember(User $user): bool
    {
        return $this->memberships()->where('user_id', $user->id)->where('status', 'approved')->exists();
    }

    public function pendingRequestFor(User $user): ?GroupMember
    {
        return $this->memberships()->where('user_id', $user->id)->where('status', 'pending')->first();
    }

    public function getAvatarUrlAttribute(): ?string
    {
        return $this->avatar_path ? route('media.show', ['path' => $this->avatar_path]) : null;
    }

    public function getCoverUrlAttribute(): ?string
    {
        return $this->cover_photo_path ? route('media.show', ['path' => $this->cover_photo_path]) : null;
    }

    /** Discovery list only ever shows public groups (GRP-07). */
    public function scopeDiscoverable($query)
    {
        return $query->where('privacy', self::PRIVACY_PUBLIC);
    }

    public function canPost(User $user): bool
    {
        return $this->membershipFor($user) !== null;
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
