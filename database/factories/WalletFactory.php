<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\User;
use App\Models\Wallet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Wallet>
 */
class WalletFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'balance' => 0,
            'currency' => 'XAF',
            'is_frozen' => false,
        ];
    }

    /**
     * Create a wallet with a positive balance.
     */
    public function withBalance(float $amount = 10000.00): static
    {
        return $this->state([
            'balance' => $amount,
        ]);
    }

    /**
     * Create a frozen wallet.
     */
    public function frozen(): static
    {
        return $this->state([
            'is_frozen' => true,
        ]);
    }
}
