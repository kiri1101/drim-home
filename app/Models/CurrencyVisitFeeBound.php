<?php

declare(strict_types=1);

namespace App\Models;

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
 * @property int $currency_id
 * @property string $min_fee
 * @property string $max_fee
 * @property string $default_fee
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['currency_id', 'min_fee', 'max_fee', 'default_fee'])]
class CurrencyVisitFeeBound extends Model
{
    use HasFactory, HasUuid, SoftDeletes;

    protected $casts = [
        'min_fee' => 'decimal:2',
        'max_fee' => 'decimal:2',
        'default_fee' => 'decimal:2',
    ];

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }
}
