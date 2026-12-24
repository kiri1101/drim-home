<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ProfileActiveName;
use App\Enums\ProfileStatus;
use App\Models\Country;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class ProfileFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'country_id' => Country::firstWhere('iso_code', 'CM')?->id,
            'active_name' => ProfileActiveName::PERSONAL,
            'status' => ProfileStatus::ACTIVE,
            'tz' => 'Africa/Douala',
        ];
    }

    public function inCountry(Country $country): static
    {
        return $this->state([
            'country_id' => $country->id,
        ]);
    }
}
