<?php

declare(strict_types=1);

namespace App\Services\Onboarding;

use App\Models\Location;
use App\Models\PropertyType;
use App\Models\RenterSituation;
use App\Models\SearchPreference;
use App\Models\User;

class OnboardingService
{
    /**
     * Create or update the user's renter situation.
     *
     * @param  array<string, mixed>  $data
     */
    public function storeRenterSituation(User $user, array $data): RenterSituation
    {
        return $user->renterSituation()->updateOrCreate(
            ['user_id' => $user->id],
            $data,
        );
    }

    /**
     * Update the user's renter situation.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateRenterSituation(RenterSituation $renterSituation, array $data): RenterSituation
    {
        $renterSituation->update($data);

        return $renterSituation->fresh();
    }

    /**
     * Mark the renter situation as completed.
     */
    public function completeRenterSituation(RenterSituation $renterSituation): RenterSituation
    {
        $renterSituation->update(['completed_at' => now()]);

        return $renterSituation->fresh();
    }

    /**
     * Create a search preference for the user.
     *
     * @param  array<string, mixed>  $data
     */
    public function storeSearchPreference(User $user, array $data): SearchPreference
    {
        $data = $this->resolveUuids($data);

        return $user->searchPreferences()->create($data);
    }

    /**
     * Update a search preference.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateSearchPreference(SearchPreference $searchPreference, array $data): SearchPreference
    {
        $data = $this->resolveUuids($data);

        $searchPreference->update($data);

        return $searchPreference->fresh();
    }

    /**
     * Soft-delete a search preference.
     */
    public function deleteSearchPreference(SearchPreference $searchPreference): void
    {
        $searchPreference->delete();
    }

    /**
     * Resolve UUID references to internal IDs for database storage.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function resolveUuids(array $data): array
    {
        if (isset($data['property_type_id'])) {
            $data['property_type_id'] = PropertyType::where('uuid', $data['property_type_id'])->value('id');
        }

        if (isset($data['location_id'])) {
            $data['location_id'] = Location::where('uuid', $data['location_id'])->value('id');
        }

        return $data;
    }
}
