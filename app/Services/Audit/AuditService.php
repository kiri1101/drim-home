<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Single entry point for the audit trail.
 *
 * Built in Phase 12.2 to record what administrators do, and generalised here to
 * any actor. The forensic questions asked during an incident are mostly about
 * accounts rather than administrators — "when did this address change, and to
 * what" is the first thing anyone looks for in a suspected takeover, and nothing
 * recorded it until now.
 *
 * **Deliberately not a log of everything.** Recording every action would put a
 * write on every request, grow without bound, and produce the single most
 * sensitive table in the system — a complete history of what every user did. The
 * trail covers a bounded set of security- and money-relevant events, enumerated
 * in {@see AuditAction}, and adding to it should be a decision rather than a
 * reflex.
 */
class AuditService
{
    /**
     * Append an audit row.
     *
     * @param  User|null  $actor  null for events with no human behind them — a
     *                            scheduled sweep, a rate-limiter trip
     * @param  string  $action  stable slug, e.g. `user.suspended` (frontend maps copy)
     * @param  Model|null  $target  the entity the action was performed against
     * @param  array<string, mixed>  $metadata  reason / before-after / any context
     */
    public function record(?User $actor, string $action, ?Model $target = null, array $metadata = []): AuditLog
    {
        return AuditLog::create([
            'actor_id' => $actor?->id,
            'action' => $action,
            'target_type' => $target?->getMorphClass(),
            'target_id' => $target?->getKey(),
            'metadata' => $metadata === [] ? null : $metadata,
        ]);
    }
}
