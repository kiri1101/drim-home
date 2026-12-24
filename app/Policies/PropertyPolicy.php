<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Property;
use App\Models\User;
use App\Policies\Concerns\FreezesPublishedContent;
use Illuminate\Auth\Access\Response;

class PropertyPolicy
{
    use FreezesPublishedContent;

    public function view(User $user, Property $property): bool
    {
        return $user->id === $property->owner_id;
    }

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
