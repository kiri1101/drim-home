<?php

declare(strict_types=1);

namespace App\Services\Retention\Rules;

use App\Models\SavedSearchAlert;
use App\Models\SearchPreference;
use App\Services\Retention\RetentionRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class RemovedSearchesRule extends RetentionRule
{
    public function name(): string
    {
        return 'removed searches';
    }

    public function due(): Builder
    {
        return SearchPreference::onlyTrashed()->where('deleted_at', '<=', $this->periods->cutoff('deleted'));
    }

    public function erase(Model $record): void
    {
        SavedSearchAlert::withTrashed()->where('search_preference_id', $record->getKey())->forceDelete();
        $record->forceDelete();
    }
}
