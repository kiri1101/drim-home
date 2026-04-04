<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MarketActivityStatus;
use App\Enums\MarketActivityType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $property_id
 * @property int $user_id
 * @property MarketActivityType $type
 * @property string $price
 * @property string $currency
 * @property MarketActivityStatus $status
 * @property \Illuminate\Support\Carbon|null $available_from
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 */
#[
    Fillable([
        'property_id',
        'user_id',
        'type',
        'price',
        'currency',
        'status',
        'available_from',
    ])
]
class MarketActivity extends Model
{
    use SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => MarketActivityType::class,
            'status' => MarketActivityStatus::class,
            'available_from' => 'date',
        ];
    }
}
