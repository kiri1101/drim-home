<?php

declare(strict_types=1);

namespace App\Services\Retention\Rules;

use App\Enums\VisitStatus;
use App\Models\Visit;
use App\Services\Retention\RetentionRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class VisitPositionsRule extends RetentionRule
{
    private const array COLUMNS = ['renter_latitude', 'renter_longitude', 'agent_latitude', 'agent_longitude'];

    public function name(): string
    {
        return 'positions at visits';
    }

    public function due(): Builder
    {
        return Visit::withTrashed()
            ->where('scheduled_at', '<=', $this->periods->cutoff('visit_positions'))
            ->where('status', '!=', VisitStatus::DISPUTED)
            ->whereAny(self::COLUMNS, '!=', null);
    }

    public function erase(Model $record): void
    {
        $record->update(array_fill_keys(self::COLUMNS, null));
    }
}
