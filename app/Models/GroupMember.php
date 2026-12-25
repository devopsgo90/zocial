<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * TASK-133: pivot membership row with its own identity so admin endpoints
 * can patch role/status without touching the users relationship directly.
 */
#[Fillable(['group_id', 'user_id', 'role', 'status', 'joined_at'])]
class GroupMember extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['joined_at' => 'datetime'];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
