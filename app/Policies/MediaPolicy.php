<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Property;
use App\Models\User;
use App\Policies\Concerns\FreezesPublishedContent;
use Illuminate\Auth\Access\Response;

class MediaPolicy
{
    use FreezesPublishedContent;

    public function view(User $user, Media $medium): bool
    {
        return $this->resolveOwnerProperty($medium)?->owner_id === $user->id;
    }

    public function update(User $user, Media $medium): Response|bool
    {
        return $this->guard($user, $medium);
    }

    public function delete(User $user, Media $medium): Response|bool
    {
        return $this->guard($user, $medium);
    }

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
