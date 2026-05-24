<?php

declare(strict_types=1);

namespace App\Events\Visit;

use App\Models\User;
use App\Models\Visit;
use App\Services\Visit\VisitConfirmationService;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired by {@see VisitConfirmationService::penalize()} when a
 * scheduled visit ages past its confirmation grace window. Carries the offender
 * — the party who absorbed the no-show penalty — so Phase 10 can notify them
 * that their visit expired and their trust score took the hit.
 */
class VisitNoShow
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Visit $visit,
        public readonly User $offender,
    ) {}
}
