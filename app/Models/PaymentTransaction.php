<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Append-only payment gateway transaction log.
 *
 * @property int $id
 * @property string $uuid
 * @property int $user_id
 * @property int $wallet_id
 * @property int $currency_id
 * @property string $gateway
 * @property string|null $gateway_transaction_id
 * @property string $purpose
 * @property int|null $visit_id
 * @property string $amount
 * @property PaymentMethod|null $payment_method
 * @property PaymentStatus $status
 * @property array<string, mixed>|null $gateway_response
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PaymentTransaction extends Model
{
    use HasFactory, HasUuid;

    public const PURPOSE_TOPUP = 'topup';

    public const PURPOSE_VISIT_BOOKING = 'visit_booking';

    protected $guarded = ['id', 'uuid'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'payment_method' => PaymentMethod::class,
            'status' => PaymentStatus::class,
            'gateway_response' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    /**
     * Set on visit_booking-purpose payments; null on plain top-ups.
     */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }
}
