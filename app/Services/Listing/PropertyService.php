<?php

declare(strict_types=1);

namespace App\Services\Listing;

use App\Models\Amenity;
use App\Models\Location;
use App\Models\Property;
use App\Models\PropertyType;
use App\Models\User;
use App\Policies\PropertyPolicy;
use Illuminate\Support\Facades\DB;

class PropertyService
{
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

    public function update(Property $property, array $data): Property
    {
        return DB::transaction(function () use ($property, $data): Property {
            $locked = $this->lockUnlessLive($property);

            $amenityUuids = $data['amenity_ids'] ?? null;
            unset($data['amenity_ids']);

            $data = $this->resolveUuids($data);

            $locked->update($data);

            if ($amenityUuids !== null) {
                $amenityIds = Amenity::whereIn('uuid', $amenityUuids)->pluck('id')->all();
                $locked->amenities()->sync($amenityIds);
            }

            return $locked->fresh(['owner', 'propertyType', 'location', 'amenities', 'media']);
        });
    }

    public function delete(Property $property): void
    {
        DB::transaction(function () use ($property): void {
            $locked = $this->lockUnlessLive($property);

            $locked->marketActivities()->get()->each->delete();
            $locked->delete();
        });
    }

    private function lockUnlessLive(Property $property): Property
    {
        $locked = Property::query()->whereKey($property->id)->lockForUpdate()->firstOrFail();

        if ($locked->isLive()) {
            PropertyPolicy::deniedBecausePublished('property')->authorize();
        }

        return $locked;
    }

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
