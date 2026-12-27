<?php

declare(strict_types=1);

namespace App\Services\Retention\Rules;

use App\Models\MarketActivity;
use App\Models\SavedListing;
use App\Models\Visit;
use App\Services\Retention\OpenCases;
use App\Services\Retention\RetentionPeriods;
use App\Services\Retention\RetentionRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class DeletedListingsRule extends RetentionRule
{
    public function __construct(
        RetentionPeriods $periods,
        private OpenCases $openCases,
    ) {
        parent::__construct($periods);
    }

    public function name(): string
    {
        return 'deleted listings';
    }

    public function due(): Builder
    {
        return MarketActivity::onlyTrashed()
            ->where('deleted_at', '<=', $this->periods->cutoff('deleted'))
            ->whereNotIn('id', Visit::withTrashed()->select('market_activity_id'))
            ->whereNotIn('id', $this->openCases->reportedListings())
            ->whereDoesntHave('media');
    }

    public function erase(Model $record): void
    {
        SavedListing::withTrashed()->where('market_activity_id', $record->getKey())->forceDelete();
        $record->forceDelete();
    }
}
