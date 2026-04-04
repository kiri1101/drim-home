<?php

declare(strict_types=1);

namespace App\Services\Listing;

use App\Models\Amenity;
use App\Models\Location;
use App\Models\Property;
use App\Models\PropertyType;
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
            $amenityUuids = $data['amenity_ids'] ?? [];
            unset($data['amenity_ids']);

            $data = $this->resolveUuids($data);

            $property = $user->properties()->create($data);

            if ($amenityUuids) {
                $amenityIds = Amenity::whereIn('uuid', $amenityUuids)->pluck('id')->all();
                $property->amenities()->sync($amenityIds);
            }

            return $property->load(['owner', 'propertyType', 'location', 'amenities', 'media']);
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
            $amenityUuids = $data['amenity_ids'] ?? null;
            unset($data['amenity_ids']);

            $data = $this->resolveUuids($data);

            $property->update($data);

            if ($amenityUuids !== null) {
                $amenityIds = Amenity::whereIn('uuid', $amenityUuids)->pluck('id')->all();
                $property->amenities()->sync($amenityIds);
            }

            return $property->fresh(['owner', 'propertyType', 'location', 'amenities', 'media']);
        });
    }

    /**
     * Soft-delete a property.
     */
    public function delete(Property $property): void
    {
        $property->delete();
    }

    /**
     * Resolve UUID references to internal IDs for database storage.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function resolveUuids(array $data): array
    {
        if (isset($data['location_id'])) {
            $data['location_id'] = Location::where('uuid', $data['location_id'])->value('id');
        }

        if (isset($data['property_type_id'])) {
            $data['property_type_id'] = PropertyType::where('uuid', $data['property_type_id'])->value('id');
        }

        return $data;
    }
}
