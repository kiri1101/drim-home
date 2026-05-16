<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Models\Concerns\HasUuid;
use Database\Factories\PaymentTransactionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Append-only payment-gateway transaction log. Phase 11.5 rebuild —
 * subscription-shaped, so `plan_id` (nullable) replaces the historical
 * `wallet_id` / `visit_id`. Future non-subscription purposes can leave
 * `plan_id` null and key off `purpose` instead.
 *
 * @property int $id
 * @property string $uuid
 * @property int $user_id
 * @property int $currency_id
 * @property int|null $plan_id
 * @property string $gateway
 * @property string|null $gateway_transaction_id
 * @property PaymentPurpose $purpose
 * @property string $amount
 * @property PaymentMethod|null $payment_method
 * @property PaymentStatus $status
 * @property array<string, mixed>|null $gateway_response
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'user_id',
    'currency_id',
    'plan_id',
    'gateway',
    'gateway_transaction_id',
    'purpose',
    'amount',
    'payment_method',
    'status',
    'gateway_response',
])]
class PaymentTransaction extends Model
{
    /** @use HasFactory<PaymentTransactionFactory> */
    use HasFactory, HasUuid;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'purpose' => PaymentPurpose::class,
            'payment_method' => PaymentMethod::class,
            'status' => PaymentStatus::class,
            'gateway_response' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }
}
