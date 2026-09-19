<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Models\Visit;

/**
 * A visit is a two-party record (renter + agent). Either party may view,
 * cancel, or confirm attendance; only the agent accepts a request (#129), and
 * disputes are renter-only, mirroring the off-platform settlement model where
 * only the paying renter can escalate. Admin dispute resolution is gated by
 * the `role:admin` middleware, not this policy.
 */
class VisitPolicy
{
    public function view(User $user, Visit $visit): bool
    {
        return $this->isParty($user, $visit);
    }

    public function accept(User $user, Visit $visit): bool
    {
        return $user->id === $visit->agent_id;
    }

    public function cancel(User $user, Visit $visit): bool
    {
        return $this->isParty($user, $visit);
    }

    public function confirm(User $user, Visit $visit): bool
    {
        return $this->isParty($user, $visit);
    }

    public function dispute(User $user, Visit $visit): bool
    {
        return $user->id === $visit->renter_id;
    }

    private function isParty(User $user, Visit $visit): bool
    {
        return $user->id === $visit->renter_id || $user->id === $visit->agent_id;
    }
}
