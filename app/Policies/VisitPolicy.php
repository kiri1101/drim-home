<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Models\Visit;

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
