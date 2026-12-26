<?php

declare(strict_types=1);

namespace App\Services\Listing;

use App\Enums\MarketActivityStatus;
use App\Models\SavedListing;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Database\Eloquent\Builder;

class LiveListingRanking
{
    public function bestFirst(User $agent): Builder
    {
        return $this->withPopularity($agent->marketActivities()->getQuery())
            ->where('status', MarketActivityStatus::ACTIVE->value)
            ->orderByRaw('kept_at IS NULL')
            ->orderByDesc('saves_count')
            ->orderByDesc('visit_requests_count')
            ->orderByRaw('COALESCE(published_at, created_at) DESC')
            ->orderByDesc('id');
    }

    public function withPopularity(Builder $listings): Builder
    {
        return $listings
            ->select('market_activities.*')
            ->selectSub(
                SavedListing::query()
                    ->selectRaw('COUNT(DISTINCT saved_listings.user_id)')
                    ->whereColumn('saved_listings.market_activity_id', 'market_activities.id')
                    ->whereColumn('saved_listings.user_id', '<>', 'market_activities.user_id'),
                'saves_count',
            )
            ->selectSub(
                Visit::query()
                    ->selectRaw('COUNT(DISTINCT visits.renter_id)')
                    ->whereColumn('visits.market_activity_id', 'market_activities.id')
                    ->whereColumn('visits.renter_id', '<>', 'market_activities.user_id'),
                'visit_requests_count',
            );
    }
}
