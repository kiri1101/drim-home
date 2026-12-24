<?php

declare(strict_types=1);

namespace App\Events\Visit;

use App\Enums\DisputeOutcome;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class DisputeResolved
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Visit $visit,
        public readonly DisputeOutcome $outcome,
        public readonly User $admin,
    ) {}
}
