<?php

declare(strict_types=1);

namespace App\Services\Retention\Rules;

use App\Models\Property;
use App\Services\Retention\RetentionPeriods;
use App\Services\Retention\RetentionRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class DeletedPropertiesRule extends RetentionRule
{
    public function __construct(
        RetentionPeriods $periods,
        private DeletedListingsRule $listings,
    ) {
        parent::__construct($periods);
    }

    public function name(): string
    {
        return 'deleted properties';
    }

    public function due(): Builder
    {
        return $this->expired()
            ->whereDoesntHave('marketActivities', fn (Builder $listing): Builder => $listing->withTrashed())
            ->whereDoesntHave('media');
    }

    public function expected(): int
    {
        return $this->expired()
            ->whereDoesntHave('marketActivities', fn (Builder $listing): Builder => $listing->withTrashed()
                ->whereNotIn('id', $this->listings->due()->select('id')))
            ->count();
    }

    public function erase(Model $record): void
    {
        $record->forceDelete();
    }

    private function expired(): Builder
    {
        return Property::onlyTrashed()->where('deleted_at', '<=', $this->periods->cutoff('deleted'));
    }
}
