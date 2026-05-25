<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Property;
use App\Models\User;

/**
 * Media is polymorphic — attached to either a Property directly or to a
 * MarketActivity (which belongs to a property). Either way authorization
 * resolves back to the owning property's agent.
 */
class MediaPolicy
{
    public function update(User $user, Media $medium): bool
    {
        return $this->ownsMedium($user, $medium);
    }

    public function delete(User $user, Media $medium): bool
    {
        return $this->ownsMedium($user, $medium);
    }

    private function ownsMedium(User $user, Media $medium): bool
    {
        $property = $this->resolveOwnerProperty($medium);

        return $property !== null && $property->owner_id === $user->id;
    }

    /**
     * Resolve the owning Property from a media item, regardless of morph type.
     */
    private function resolveOwnerProperty(Media $medium): ?Property
    {
        if ($medium->mediable_type === Property::class) {
            return Property::find($medium->mediable_id);
        }

        if ($medium->mediable_type === MarketActivity::class) {
            return MarketActivity::find($medium->mediable_id)?->property;
        }

        return null;
    }
}
