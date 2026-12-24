<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\MarketActivity;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class SavedListingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'market_activity_id' => MarketActivity::factory(),
        ];
    }
}
