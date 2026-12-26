<?php

declare(strict_types=1);

namespace App\Services\Subscription;

use App\Enums\LocationType;
use App\Enums\ProfileStatus;
use App\Enums\UserRole;
use App\Models\Location;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class PromotionGroup
{
    public function agents(array $group = []): Builder
    {
        return User::query()
            ->whereHas('roles', fn (Builder $role): Builder => $role->where('name', UserRole::Agent->value))
            ->whereDoesntHave('profile', fn (Builder $profile): Builder => $profile->where('status', ProfileStatus::SUSPENDED->value))
            ->when($group['neighbourhoods'] ?? [], fn (Builder $query, array $ids): Builder => $query
                ->whereHas('properties', fn (Builder $property): Builder => $property->whereIn('location_id', $ids)))
            ->when($group['registered_from'] ?? null, fn (Builder $query, string $day): Builder => $query
                ->where('created_at', '>=', $this->startOf($day)))
            ->when($group['registered_until'] ?? null, fn (Builder $query, string $day): Builder => $query
                ->where('created_at', '<', $this->endOf($day)));
    }

    public function fromInput(array $input): array
    {
        $chosen = $input['neighbourhoods'] ?? [];
        $found = $chosen === [] ? [] : Location::query()
            ->where('type', LocationType::Neighborhood->value)
            ->whereIn('uuid', $chosen)
            ->orderBy('id')
            ->pluck('id')
            ->all();

        if (count($found) !== count($chosen)) {
            throw ValidationException::withMessages(['neighbourhoods' => __('validation.neighbourhood_reference')]);
        }

        return array_filter([
            'neighbourhoods' => $found,
            'registered_from' => $input['registered_from'] ?? null,
            'registered_until' => $input['registered_until'] ?? null,
        ]);
    }

    public function neighbourhoods(array $group): Collection
    {
        return Location::withTrashed()->whereIn('id', $group['neighbourhoods'] ?? [])->orderBy('name')->get(['id', 'uuid', 'name']);
    }

    public function startOf(string $day): CarbonImmutable
    {
        return CarbonImmutable::parse($day, config('subscription.timezone'))->startOfDay()->utc();
    }

    public function endOf(string $day): CarbonImmutable
    {
        return CarbonImmutable::parse($day, config('subscription.timezone'))->addDay()->startOfDay()->utc();
    }
}
