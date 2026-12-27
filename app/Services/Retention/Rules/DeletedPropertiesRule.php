<?php

declare(strict_types=1);

namespace App\Services\Retention\Rules;

use App\Models\Property;
use App\Services\Retention\RetentionRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class DeletedPropertiesRule extends RetentionRule
{
    public function name(): string
    {
        return 'deleted properties';
    }

    public function due(): Builder
    {
        return Property::onlyTrashed()
            ->where('deleted_at', '<=', $this->periods->cutoff('deleted'))
            ->whereDoesntHave('marketActivities', fn (Builder $listing): Builder => $listing->withTrashed())
            ->whereDoesntHave('media');
    }

    public function erase(Model $record): void
    {
        $record->forceDelete();
    }
}
