<?php

declare(strict_types=1);

namespace App\Services\Listing;

use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PropertyService
{
    /**
     * Create a property and sync amenities.
     *
     * @param  array<string, mixed>  $data
     */
    public function store(User $user, array $data): Property
    {
        return DB::transaction(function () use ($user, $data): Property {
            $amenityIds = $data['amenity_ids'] ?? [];
            unset($data['amenity_ids']);

            $property = $user->properties()->create($data);

            if ($amenityIds) {
                $property->amenities()->sync($amenityIds);
            }

            return $property->load(['propertyType', 'location', 'amenities', 'media']);
        });
    }

    /**
     * Update a property and sync amenities.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Property $property, array $data): Property
    {
        return DB::transaction(function () use ($property, $data): Property {
            $amenityIds = $data['amenity_ids'] ?? null;
            unset($data['amenity_ids']);

            $property->update($data);

            if ($amenityIds !== null) {
                $property->amenities()->sync($amenityIds);
            }

            return $property->fresh(['propertyType', 'location', 'amenities', 'media']);
        });
    }

    /**
     * Soft-delete a property.
     */
    public function delete(Property $property): void
    {
        $property->delete();
    }
}
