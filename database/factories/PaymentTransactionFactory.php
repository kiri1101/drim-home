<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Models\Currency;
use App\Models\PaymentTransaction;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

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
            'currency_id' => Currency::query()->where('iso_code', 'XAF')->value('id') ?? Currency::factory(),
            'plan_id' => Plan::factory(),
            'gateway' => 'cinetpay',
            'gateway_transaction_id' => 'DH-'.Str::upper(Str::random(12)),
            'purpose' => PaymentPurpose::SUBSCRIPTION_CHARGE,
            'amount' => '5000.00',
            'payment_method' => null,
            'status' => PaymentStatus::PENDING,
            'gateway_response' => null,
        ];
    }

    public function completed(): static
    {
        return $this->state(fn () => [
            'status' => PaymentStatus::COMPLETED,
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn () => [
            'status' => PaymentStatus::FAILED,
        ]);
    }
}
