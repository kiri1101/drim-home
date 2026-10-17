<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MarketActivityStatus;
use App\Enums\MarketActivityType;
use App\Models\Concerns\BumpsCatalogueCache;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $uuid
 * @property int $property_id
 * @property int $user_id
 * @property MarketActivityType $type
 * @property string $price
 * @property int $currency_id
 * @property int $country_id
 * @property string $visit_fee
 * @property MarketActivityStatus $status
 * @property Carbon|null $available_from
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[
    Fillable([
        'property_id',
        'type',
        'price',
        'currency_id',
        'country_id',
        'visit_fee',
        'status',
        'available_from',
    ])
]
class MarketActivity extends Model
{
    use BumpsCatalogueCache, HasFactory, HasUuid, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => MarketActivityType::class,
            'status' => MarketActivityStatus::class,
            'available_from' => 'date',
            'visit_fee' => 'decimal:2',
        ];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function media(): MorphMany
    {
        return $this->morphMany(Media::class, 'mediable');
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }
}
