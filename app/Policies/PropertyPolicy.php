<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Property;
use App\Models\User;

/**
 * A property is fully owned by the agent who created it. Viewing, updating,
 * deleting, and attaching media are all gated on ownership; there is no shared
 * or delegated access today.
 */
class PropertyPolicy
{
    public function view(User $user, Property $property): bool
    {
        return $user->id === $property->owner_id;
    }

    public function update(User $user, Property $property): bool
    {
        return $user->id === $property->owner_id;
    }

    public function delete(User $user, Property $property): bool
    {
        return $user->id === $property->owner_id;
    }
}
