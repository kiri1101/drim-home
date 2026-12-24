<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\FeatureValueType;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class FeatureFactory extends Factory
{
    public function definition(): array
    {
        $slug = Str::slug(fake()->unique()->words(3, true));

        return [
            'slug' => $slug,
            'name' => Str::headline($slug),
            'description' => fake()->sentence(),
            'value_type' => FeatureValueType::BOOL,
        ];
    }
}
