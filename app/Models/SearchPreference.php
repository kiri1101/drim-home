<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SearchUrgency;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $uuid
 * @property int $user_id
 * @property int|null $property_type_id
 * @property int|null $location_id
 * @property string|null $min_price
 * @property string|null $max_price
 * @property int|null $min_rooms
 * @property bool|null $is_furnished
 * @property SearchUrgency|null $urgency
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable([
    'user_id',
    'property_type_id',
    'location_id',
    'min_price',
    'max_price',
    'min_rooms',
    'is_furnished',
    'urgency',
    'is_active',
])]
class SearchPreference extends Model
{
    use HasFactory, HasUuid, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'min_price' => 'decimal:2',
            'max_price' => 'decimal:2',
            'min_rooms' => 'integer',
            'is_furnished' => 'boolean',
            'urgency' => SearchUrgency::class,
            'is_active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function propertyType(): BelongsTo
    {
        return $this->belongsTo(PropertyType::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
