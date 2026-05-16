<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CampaignType;
use App\Models\Concerns\HasUuid;
use Database\Factories\PromotionalCampaignFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $uuid
 * @property string $slug
 * @property string $name
 * @property CampaignType $type
 * @property int $plan_id
 * @property array $config
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property bool $is_active
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable([
    'slug',
    'name',
    'type',
    'plan_id',
    'config',
    'starts_at',
    'ends_at',
    'is_active',
    'created_by',
])]
class PromotionalCampaign extends Model
{
    /** @use HasFactory<PromotionalCampaignFactory> */
    use HasFactory, HasUuid, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CampaignType::class,
            'config' => 'array',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function grants(): HasMany
    {
        return $this->hasMany(UserGrant::class, 'campaign_id');
    }

    /**
     * Within its calendar window and flagged active.
     */
    public function isLive(?Carbon $at = null): bool
    {
        $at ??= Carbon::now();

        if (! $this->is_active) {
            return false;
        }

        if ($this->starts_at !== null && $at->lessThan($this->starts_at)) {
            return false;
        }

        if ($this->ends_at !== null && $at->greaterThanOrEqualTo($this->ends_at)) {
            return false;
        }

        return true;
    }
}
