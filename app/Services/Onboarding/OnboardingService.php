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
    public function storeRenterSituation(User $user, array $data): RenterSituation
    {
        return $user->renterSituation()->updateOrCreate(
            ['user_id' => $user->id],
            $data,
        );
    }

    public function updateRenterSituation(RenterSituation $renterSituation, array $data): RenterSituation
    {
        $renterSituation->update($data);

        return $renterSituation->fresh();
    }

    public function completeRenterSituation(RenterSituation $renterSituation): RenterSituation
    {
        $renterSituation->update(['completed_at' => now()]);

        return $renterSituation->fresh();
    }

    public function storeSearchPreference(User $user, array $data): SearchPreference
    {
        $data = $this->resolveUuids($data);

        return $user->searchPreferences()->create($data);
    }

    public function updateSearchPreference(SearchPreference $searchPreference, array $data): SearchPreference
    {
        $data = $this->resolveUuids($data);

        $searchPreference->update($data);

        return $searchPreference->fresh();
    }

    public function deleteSearchPreference(SearchPreference $searchPreference): void
    {
        $searchPreference->delete();
    }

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
