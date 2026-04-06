<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Review;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Review>
 */
class ReviewFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $listingAccuracy = fake()->numberBetween(1, 5);
        $professionalism = fake()->numberBetween(1, 5);
        $hiddenFees = fake()->numberBetween(1, 5);

        return [
            'visit_id' => Visit::factory()->bothConfirmed(),
            'reviewer_id' => User::factory(),
            'agent_id' => User::factory(),
            'listing_accuracy' => $listingAccuracy,
            'professionalism' => $professionalism,
            'hidden_fees' => $hiddenFees,
            'overall_rating' => round(($listingAccuracy + $professionalism + $hiddenFees) / 3, 2),
            'comment' => null,
            'is_visible' => true,
        ];
    }

    public function fiveStars(): static
    {
        return $this->state(fn () => [
            'listing_accuracy' => 5,
            'professionalism' => 5,
            'hidden_fees' => 5,
            'overall_rating' => 5.00,
        ]);
    }

    public function oneStar(): static
    {
        return $this->state(fn () => [
            'listing_accuracy' => 1,
            'professionalism' => 1,
            'hidden_fees' => 1,
            'overall_rating' => 1.00,
        ]);
    }

    public function hidden(): static
    {
        return $this->state(fn () => [
            'is_visible' => false,
        ]);
    }

    public function withComment(): static
    {
        return $this->state(fn () => [
            'comment' => fake()->paragraph(),
        ]);
    }
}
