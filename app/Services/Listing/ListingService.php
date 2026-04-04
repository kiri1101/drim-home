<?php

declare(strict_types=1);

namespace App\Services\Listing;

use App\Enums\MarketActivityStatus;
use App\Models\MarketActivity;
use App\Models\SavedListing;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ListingService
{
    /**
     * Create a new market activity (listing) in draft status.
     *
     * @param  array<string, mixed>  $data
     */
    public function store(User $user, array $data): MarketActivity
    {
        $data['user_id'] = $user->id;
        $data['status'] = MarketActivityStatus::DRAFT->value;

        $listing = MarketActivity::create($data);

        return $listing->load(['property.propertyType', 'property.location', 'property.amenities']);
    }

    /**
     * Update a market activity.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(MarketActivity $listing, array $data): MarketActivity
    {
        $listing->update($data);

        return $listing->fresh(['property.propertyType', 'property.location', 'property.amenities', 'media']);
    }

    /**
     * Publish a draft listing (set to active).
     */
    public function publish(MarketActivity $listing): MarketActivity
    {
        $listing->update(['status' => MarketActivityStatus::ACTIVE->value]);

        return $listing->fresh();
    }

    /**
     * Archive a listing.
     */
    public function archive(MarketActivity $listing): MarketActivity
    {
        $listing->update(['status' => MarketActivityStatus::ARCHIVED->value]);

        return $listing->fresh();
    }

    /**
     * Soft-delete a listing.
     */
    public function delete(MarketActivity $listing): void
    {
        $listing->delete();
    }

    /**
     * Search and filter active listings.
     *
     * @param  array<string, mixed>  $filters
     */
    public function search(array $filters): LengthAwarePaginator
    {
        $query = MarketActivity::query()
            ->where('status', MarketActivityStatus::ACTIVE)
            ->with(['property.propertyType', 'property.location', 'property.amenities', 'property.media', 'user']);

        if (isset($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        if (isset($filters['min_price'])) {
            $query->where('price', '>=', $filters['min_price']);
        }

        if (isset($filters['max_price'])) {
            $query->where('price', '<=', $filters['max_price']);
        }

        if (isset($filters['location_id'])) {
            $query->whereHas('property', fn ($q) => $q->where('location_id', $filters['location_id']));
        }

        if (isset($filters['property_type_id'])) {
            $query->whereHas('property', fn ($q) => $q->where('property_type_id', $filters['property_type_id']));
        }

        if (isset($filters['min_bedrooms'])) {
            $query->whereHas('property', fn ($q) => $q->where('bedrooms', '>=', $filters['min_bedrooms']));
        }

        if (isset($filters['max_bedrooms'])) {
            $query->whereHas('property', fn ($q) => $q->where('bedrooms', '<=', $filters['max_bedrooms']));
        }

        if (isset($filters['is_furnished'])) {
            $query->whereHas('property', fn ($q) => $q->where('is_furnished', $filters['is_furnished']));
        }

        if (! empty($filters['amenity_ids'])) {
            $amenityIds = $filters['amenity_ids'];
            $query->whereHas('property', function ($q) use ($amenityIds) {
                $q->whereHas('amenities', fn ($aq) => $aq->whereIn('amenities.id', $amenityIds), '>=', count($amenityIds));
            });
        }

        $sortBy = $filters['sort_by'] ?? 'created_at';
        $sortDirection = $filters['sort_direction'] ?? 'desc';
        $query->orderBy($sortBy, $sortDirection);

        $perPage = $filters['per_page'] ?? 15;

        return $query->paginate($perPage);
    }

    /**
     * Save a listing for a user.
     */
    public function saveListing(User $user, MarketActivity $listing): SavedListing
    {
        return $user->savedListings()->firstOrCreate([
            'market_activity_id' => $listing->id,
        ]);
    }

    /**
     * Unsave a listing for a user.
     */
    public function unsaveListing(User $user, MarketActivity $listing): void
    {
        $user->savedListings()
            ->where('market_activity_id', $listing->id)
            ->delete();
    }
}
