<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Currency;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PaymentTransaction>
 */
class PaymentTransactionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'wallet_id' => Wallet::factory(),
            'gateway' => 'cinetpay',
            'gateway_transaction_id' => fake()->unique()->uuid(),
            'amount' => fake()->randomFloat(2, 1000, 50000),
            'currency_id' => Currency::firstWhere('iso_code', 'XAF')?->id,
            'payment_method' => fake()->randomElement(PaymentMethod::cases()),
            'status' => PaymentStatus::PENDING,
        ];
    }

    /**
     * A completed payment.
     */
    public function completed(): static
    {
        return $this->state([
            'status' => PaymentStatus::COMPLETED,
        ]);
    }

    /**
     * A failed payment.
     */
    public function failed(): static
    {
        return $this->state([
            'status' => PaymentStatus::FAILED,
        ]);
    }
}
