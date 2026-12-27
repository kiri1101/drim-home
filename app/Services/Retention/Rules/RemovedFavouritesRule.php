<?php

declare(strict_types=1);

namespace App\Services\Retention\Rules;

use App\Models\SavedListing;
use App\Services\Retention\RetentionRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class RemovedFavouritesRule extends RetentionRule
{
    public function name(): string
    {
        return 'removed favourites';
    }

    public function due(): Builder
    {
        return SavedListing::onlyTrashed()->where('deleted_at', '<=', $this->periods->cutoff('deleted'));
    }

    public function erase(Model $record): void
    {
        $record->forceDelete();
    }
}
