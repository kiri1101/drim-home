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

#[Fillable([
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
