<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Models\AdminAuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Single entry point for writing the admin audit trail. Every mutating admin
 * action (Phase 12.2 onward) routes through {@see record()} so the shape of an
 * audit row lives in one place.
 */
class AdminAuditService
{
    /**
     * Append an audit row for an admin action.
     *
     * @param  string  $action  stable slug, e.g. `user.suspended` (frontend maps copy)
     * @param  Model|null  $target  the entity the action was performed against
     * @param  array<string, mixed>  $metadata  reason / before-after / any context
     */
    public function record(User $admin, string $action, ?Model $target = null, array $metadata = []): AdminAuditLog
    {
        return AdminAuditLog::create([
            'admin_id' => $admin->id,
            'action' => $action,
            'target_type' => $target?->getMorphClass(),
            'target_id' => $target?->getKey(),
            'metadata' => $metadata === [] ? null : $metadata,
        ]);
    }
}
