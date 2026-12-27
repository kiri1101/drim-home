<?php

declare(strict_types=1);

namespace App\Services\Retention\Rules;

use App\Models\IdentityVerification;
use App\Services\Retention\RetentionPeriods;
use App\Services\Retention\RetentionRule;
use App\Services\Verification\IdentityPhotos;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class IdentityPhotosRule extends RetentionRule
{
    public function __construct(
        RetentionPeriods $periods,
        private IdentityPhotos $photos,
    ) {
        parent::__construct($periods);
    }

    public function name(): string
    {
        return 'identity photos';
    }

    public function due(): Builder
    {
        return $this->photos->present(IdentityVerification::withTrashed())->where(
            fn (Builder $verification): Builder => $verification
                ->where('reviewed_at', '<=', $this->periods->cutoff('identity_photos'))
                ->orWhere('photos_due_at', '<=', now()),
        );
    }

    public function erase(Model $record): void
    {
        $this->photos->erase($record);
    }
}
