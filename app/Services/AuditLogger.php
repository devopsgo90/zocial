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
        $request = request();

        return AdminAuditLog::create([
            'owner_id' => $owner?->id,
            'action' => $action,
            'target_type' => $targetType ?: null,
            'target_id' => $targetId,
            'metadata' => $metadata ?: null,
            // Hard cut: Str::limit() would append an ellipsis and exceed the
            // varchar(255) column → 500 on the audit insert (e.g. long UA on
            // failed login). Cap to the exact column size, no ellipsis.
            'ip' => mb_substr((string) $request->ip(), 0, 45),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
        ]);
    }
}
