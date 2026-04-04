<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\MarketActivity;
use App\Models\SavedListing;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SavedListing>
 */
class SavedListingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'market_activity_id' => MarketActivity::factory(),
        ];
    }
}
