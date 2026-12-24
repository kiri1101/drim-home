<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DisputeOutcome;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Database\Eloquent\Factories\Factory;

class VisitDisputeResolutionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'visit_id' => Visit::factory(),
            'admin_id' => User::factory(),
            'outcome' => DisputeOutcome::UPHELD,
            'notes' => null,
            'resolved_at' => now(),
        ];
    }
}
