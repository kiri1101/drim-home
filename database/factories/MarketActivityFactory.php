<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\MarketActivityStatus;
use App\Enums\MarketActivityType;
use App\Models\Country;
use App\Models\Currency;
use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Property;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MarketActivity>
 */
class MarketActivityFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'user_id' => User::factory(),
            'type' => MarketActivityType::RENT,
            'price' => fake()->randomFloat(2, 25000, 500000),
            'currency_id' => Currency::firstWhere('iso_code', 'XAF')?->id,
            'country_id' => Country::firstWhere('iso_code', 'CM')?->id,
            'visit_fee' => 3000,
            'status' => MarketActivityStatus::DRAFT,
            'available_from' => fake()->dateTimeBetween('now', '+3 months'),
        ];
    }

    public function forCurrency(Currency $currency): static
    {
        return $this->state([
            'currency_id' => $currency->id,
        ]);
    }

    public function inCountry(Country $country): static
    {
        return $this->state([
            'country_id' => $country->id,
        ]);
    }

    public function withVisitFee(float $fee): static
    {
        return $this->state([
            'visit_fee' => $fee,
        ]);
    }

    public function active(): static
    {
        return $this->state(fn () => [
            'status' => MarketActivityStatus::ACTIVE,
        ]);
    }

    public function draft(): static
    {
        return $this->state(fn () => [
            'status' => MarketActivityStatus::DRAFT,
        ]);
    }

    public function rented(): static
    {
        return $this->state(fn () => [
            'status' => MarketActivityStatus::RENTED,
        ]);
    }

    public function archived(): static
    {
        return $this->state(fn () => [
            'status' => MarketActivityStatus::ARCHIVED,
        ]);
    }

    public function forSale(): static
    {
        return $this->state(fn () => [
            'type' => MarketActivityType::SALE,
            'price' => fake()->randomFloat(2, 5000000, 100000000),
        ]);
    }

    /**
     * Enough photos on the listing's property to publish (#131 requires 3 by
     * default). The images are unprocessed, so the photo quality gates skip
     * them and only the count applies.
     */
    public function withPhotos(int $count = 3): static
    {
        return $this->afterCreating(function (MarketActivity $listing) use ($count): void {
            Media::factory()->count($count)->forProperty($listing->property)->create();
        });
    }
}
