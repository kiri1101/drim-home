<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PlanEndKind;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class PlanEndFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'kind' => PlanEndKind::OFFER,
            'name' => 'Agent Pro',
            'comes_down_on' => now()->toDateString(),
        ];
    }
}
