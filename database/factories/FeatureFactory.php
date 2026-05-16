<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\FeatureValueType;
use App\Models\Feature;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Feature>
 */
class FeatureFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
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
