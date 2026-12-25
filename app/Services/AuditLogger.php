<?php

namespace App\Services;

use App\Models\AdminAuditLog;
use App\Models\OwnerAccount;
use Illuminate\Support\Str;

/**
 * ADM-11: the audit writer. Append-only — there is no update/delete helper,
 * and rows carry owner + ip + user agent + json metadata so an action can be
 * reconstructed even after the session is gone.
 *
 * Login failures are recorded with owner_id = null (the credential was not
 * accepted, so there is no authenticated owner to attribute the attempt to).
 */
class AuditLogger
{
    public static function record(
        string $action,
        ?OwnerAccount $owner = null,
        string $targetType = '',
        int|string|null $targetId = null,
        array $metadata = [],
    ): AdminAuditLog {
        return AdminAuditLog::create([
            'owner_id' => $owner?->id,
            'action' => $action,
            'target_type' => $targetType ?: null,
            'target_id' => $targetId,
            'metadata' => $metadata ?: null,
            'ip' => request()->ip(),
            'user_agent' => Str::limit((string) request()->userAgent(), 255),
        ]);
    }
}
