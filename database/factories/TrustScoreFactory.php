<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\TrustScore;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TrustScore>
 */
class TrustScoreFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'score' => 50.00,
            'total_reviews' => 0,
            'avg_rating' => null,
            'disputes_won' => 0,
            'disputes_lost' => 0,
            'reports_against' => 0,
            'no_show_count' => 0,
            'last_computed_at' => null,
        ];
    }

    public function trusted(): static
    {
        return $this->state(fn () => [
            'score' => 75.00,
            'total_reviews' => 10,
            'avg_rating' => 4.50,
            'last_computed_at' => now(),
        ]);
    }

    public function lowScore(): static
    {
        return $this->state(fn () => [
            'score' => 15.00,
            'total_reviews' => 5,
            'avg_rating' => 1.50,
            'disputes_lost' => 3,
            'last_computed_at' => now(),
        ]);
    }

    public function withReviews(int $count = 5): static
    {
        $avgRating = round(fake()->randomFloat(2, 2.0, 5.0), 2);

        return $this->state(fn () => [
            'total_reviews' => $count,
            'avg_rating' => $avgRating,
            'last_computed_at' => now(),
        ]);
    }
}
