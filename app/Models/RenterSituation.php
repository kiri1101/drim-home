<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\RenterSituation as RenterSituationEnum;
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
 * @property RenterSituationEnum $situation
 * @property string|null $searching_for
 * @property string|null $current_city
 * @property string|null $current_neighborhood
 * @property string|null $current_property_type
 * @property string|null $current_rent
 * @property string $current_rent_currency
 * @property array<string, mixed>|null $extra_data
 * @property Carbon|null $completed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable([
    'user_id',
    'situation',
    'searching_for',
    'current_city',
    'current_neighborhood',
    'current_property_type',
    'current_rent',
    'current_rent_currency',
    'extra_data',
    'completed_at',
])]
class RenterSituation extends Model
{
    use HasFactory, HasUuid, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'situation' => RenterSituationEnum::class,
            'current_rent' => 'decimal:2',
            'extra_data' => 'array',
            'completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
