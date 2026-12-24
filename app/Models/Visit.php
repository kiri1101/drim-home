<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\VisitStatus;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'market_activity_id',
    'renter_id',
    'agent_id',
    'scheduled_at',
    'visit_fee',
    'status',
    'renter_confirmed_at',
    'agent_confirmed_at',
    'auto_released_at',
    'renter_latitude',
    'renter_longitude',
    'agent_latitude',
    'agent_longitude',
])]
class Visit extends Model
{
    use HasFactory, HasUuid, SoftDeletes;

    protected function casts(): array
    {
        return [
            'status' => VisitStatus::class,
            'visit_fee' => 'decimal:2',
            'scheduled_at' => 'datetime',
            'renter_confirmed_at' => 'datetime',
            'agent_confirmed_at' => 'datetime',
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

    public function conversation(): HasOne
    {
        return $this->hasOne(Conversation::class);
    }

    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }
}
