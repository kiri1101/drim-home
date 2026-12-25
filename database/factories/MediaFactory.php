<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\MediaType;
use App\Models\Media;
use App\Models\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

class MediaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'mediable_type' => Property::class,
            'mediable_id' => Property::factory(),
            'type' => MediaType::IMAGE,
            'url' => fake()->imageUrl(640, 480, 'apartment'),
            'mime_type' => 'image/jpeg',
            'size' => fake()->numberBetween(100000, 5000000),
            'alt_text' => fake()->sentence(3),
            'is_primary' => false,
            'order' => 0,
        ];
    }

    public function primary(): static
    {
        return $this->state(fn () => [
            'is_primary' => true,
        ]);
    }

    public function processed(array $attributes = []): static
    {
        return $this->afterCreating(fn (Media $media) => $media->forceFill([
            'processed_at' => now(),
            'width' => 1600,
            'height' => 1200,
            ...$attributes,
        ])->save());
    }

    public function video(): static
    {
        return $this->state(fn () => [
            'type' => MediaType::VIDEO,
            'mime_type' => 'video/mp4',
            'size' => fake()->numberBetween(5000000, 50000000),
        ]);
    }

    public function forProperty(Property $property): static
    {
        return $this->state(fn () => [
            'mediable_type' => Property::class,
            'mediable_id' => $property->id,
        ]);
    }
}
