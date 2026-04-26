<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $uuid
 * @property string $iso_code
 * @property string $name
 * @property string $phone_prefix
 * @property int $default_currency_id
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['iso_code', 'name', 'phone_prefix', 'default_currency_id', 'is_active'])]
class Country extends Model
{
    use HasFactory, HasUuid, SoftDeletes;

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function defaultCurrency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'default_currency_id');
    }

    public function currencies(): BelongsToMany
    {
        return $this->belongsToMany(Currency::class)->withPivot('is_default')->withTimestamps();
    }

    public function paymentGateways(): BelongsToMany
    {
        return $this->belongsToMany(PaymentGateway::class, 'country_currency_gateway')
            ->withPivot(['currency_id', 'is_default'])
            ->withTimestamps();
    }
}
