<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\WalletTransactionType;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WalletTransaction>
 */
class WalletTransactionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'wallet_id' => Wallet::factory(),
            'type' => WalletTransactionType::TOPUP,
            'amount' => fake()->randomFloat(2, 500, 50000),
            'balance_after' => fake()->randomFloat(2, 0, 100000),
            'description' => fake()->sentence(),
        ];
    }

    /**
     * A top-up transaction.
     */
    public function topup(float $amount = 10000.00, float $balanceAfter = 10000.00): static
    {
        return $this->state([
            'type' => WalletTransactionType::TOPUP,
            'amount' => $amount,
            'balance_after' => $balanceAfter,
        ]);
    }

    /**
     * A withdrawal transaction.
     */
    public function withdrawal(float $amount = 5000.00, float $balanceAfter = 5000.00): static
    {
        return $this->state([
            'type' => WalletTransactionType::WITHDRAWAL,
            'amount' => $amount,
            'balance_after' => $balanceAfter,
        ]);
    }
}
