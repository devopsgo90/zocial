<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only record of every administrative action (ADM-11).
 *
 * No update/delete helpers exist on this model by design. Retention is a
 * database concern handled by the backup/cron scripts, never by the app.
 */
class AdminAuditLog extends Model
{
    protected $table = 'admin_audit_logs';

    const UPDATED_AT = null;

    protected $fillable = [
        'owner_id',
        'action',
        'target_type',
        'target_id',
        'metadata',
        'ip',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /** Read-only association for the System Activity viewer (TASK-253). */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(OwnerAccount::class);
    }
}
