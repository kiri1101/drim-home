<?php

declare(strict_types=1);

namespace App\Services\Retention\Rules;

use App\Models\IdentityVerification;
use App\Services\Retention\RetentionRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class WithdrawnIdentitiesRule extends RetentionRule
{
    public function name(): string
    {
        return 'withdrawn identity requests';
    }

    public function due(): Builder
    {
        return IdentityVerification::onlyTrashed()
            ->whereNull('selfie_path')
            ->where('deleted_at', '<=', $this->periods->cutoff('deleted'));
    }

    public function erase(Model $record): void
    {
        $record->auditLogs()->delete();
        $record->forceDelete();
    }
}
