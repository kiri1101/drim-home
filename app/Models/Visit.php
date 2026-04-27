<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EscrowStatus;
use App\Enums\VisitStatus;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $uuid
 * @property int $market_activity_id
 * @property int $renter_id
 * @property int $agent_id
 * @property Carbon|null $scheduled_at
 * @property string $visit_fee
 * @property int $currency_id
 * @property VisitStatus $status
 * @property EscrowStatus|null $escrow_status
 * @property Carbon|null $renter_confirmed_at
 * @property Carbon|null $agent_confirmed_at
 * @property Carbon|null $escrow_deadline_at
 * @property Carbon|null $auto_released_at
 * @property string|null $renter_latitude
 * @property string|null $renter_longitude
 * @property string|null $agent_latitude
 * @property string|null $agent_longitude
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable([
    'market_activity_id',
    'renter_id',
    'agent_id',
    'scheduled_at',
    'visit_fee',
    'currency_id',
    'status',
    'escrow_status',
    'renter_confirmed_at',
    'agent_confirmed_at',
    'escrow_deadline_at',
    'auto_released_at',
    'renter_latitude',
    'renter_longitude',
    'agent_latitude',
    'agent_longitude',
])]
class Visit extends Model
{
    use HasFactory, HasUuid, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => VisitStatus::class,
            'escrow_status' => EscrowStatus::class,
            'visit_fee' => 'decimal:2',
            'scheduled_at' => 'datetime',
            'renter_confirmed_at' => 'datetime',
            'agent_confirmed_at' => 'datetime',
            'escrow_deadline_at' => 'datetime',
            'auto_released_at' => 'datetime',
            'renter_latitude' => 'decimal:7',
            'renter_longitude' => 'decimal:7',
            'agent_latitude' => 'decimal:7',
            'agent_longitude' => 'decimal:7',
        ];
    }

    public function marketActivity(): BelongsTo
    {
        return $this->belongsTo(MarketActivity::class);
    }

    public function renter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'renter_id');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function conversation(): HasOne
    {
        return $this->hasOne(Conversation::class);
    }

    /**
     * Wallet transactions referencing this visit (escrow hold/release/refund).
     */
    public function walletTransactions(): MorphMany
    {
        return $this->morphMany(WalletTransaction::class, 'reference');
    }

    /**
     * Get the review for this visit.
     */
    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }
}
