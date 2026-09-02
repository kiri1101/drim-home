<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Property;
use App\Models\User;
use App\Policies\Concerns\FreezesPublishedContent;
use Illuminate\Auth\Access\Response;

/**
 * Media is polymorphic — attached to either a Property directly or to a
 * MarketActivity (which belongs to a property). Either way authorization
 * resolves back to the owning property's agent.
 */
class MediaPolicy
{
    use FreezesPublishedContent;

    /**
     * Setting a new primary photo on a live listing changes the first thing a
     * renter sees, so it is frozen with everything else (#102).
     */
    public function update(User $user, Media $medium): Response|bool
    {
        return $this->guard($user, $medium);
    }

    public function delete(User $user, Media $medium): Response|bool
    {
        return $this->guard($user, $medium);
    }

    /**
     * Ownership first, then the freeze — in that order, so someone else's media
     * returns a bare 403 rather than confirming it exists by explaining that it is
     * published.
     */
    private function guard(User $user, Media $medium): Response|bool
    {
        $property = $this->resolveOwnerProperty($medium);

        if ($property === null || $property->owner_id !== $user->id) {
            return false;
        }

        return $this->propertyIsLive($property)
            ? $this->deniedBecausePublished('photo')
            : true;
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
