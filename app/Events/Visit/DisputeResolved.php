<?php

declare(strict_types=1);

namespace App\Events\Visit;

use App\Enums\DisputeOutcome;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired after an admin resolves a disputed visit. Phase 10 (Notifications)
 * will register the listener that surfaces the outcome to both parties;
 * for now this is a recorded event without an externalised side effect.
 */
class DisputeResolved
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Visit $visit,
        public readonly DisputeOutcome $outcome,
        public readonly User $admin,
    ) {}
}
