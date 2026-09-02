<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Property;
use App\Models\User;
use App\Policies\Concerns\FreezesPublishedContent;
use Illuminate\Auth\Access\Response;

/**
 * A property is fully owned by the agent who created it. Viewing, updating,
 * deleting, and attaching media are all gated on ownership; there is no shared
 * or delegated access today.
 */
class PropertyPolicy
{
    use FreezesPublishedContent;

    public function view(User $user, Property $property): bool
    {
        return $user->id === $property->owner_id;
    }

    /**
     * Frozen while **any** listing on this property is live (#102).
     *
     * This is also the gate on attaching media — `MediaController::store()`
     * authorizes `update` against the property — so one rule stops both the title
     * being rewritten and the photos being swapped underneath a live listing.
     */
    public function update(User $user, Property $property): Response|bool
    {
        if ($user->id !== $property->owner_id) {
            return false;
        }

        return $this->propertyIsLive($property)
            ? $this->deniedBecausePublished('property')
            : true;
    }

    public function delete(User $user, Property $property): Response|bool
    {
        if ($user->id !== $property->owner_id) {
            return false;
        }

        return $this->propertyIsLive($property)
            ? $this->deniedBecausePublished('property')
            : true;
    }
}
