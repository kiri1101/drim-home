<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CampaignType;
use App\Enums\PromotionStatus;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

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
    use HasFactory, HasUuid, SoftDeletes;

    protected function casts(): array
    {
        return [
            'type' => CampaignType::class,
            'config' => 'array',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'stopped_at' => 'datetime',
            'disabled_at' => 'datetime',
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

    public function scopePromotions(Builder $query): Builder
    {
        return $query->where('type', CampaignType::PROMOTION->value);
    }

    public function scopeAutomaticOffers(Builder $query): Builder
    {
        return $query->where('type', '<>', CampaignType::PROMOTION->value);
    }

    public function status(): PromotionStatus
    {
        return match (true) {
            $this->starts_at->isFuture() => PromotionStatus::SCHEDULED,
            $this->isLive() => PromotionStatus::RUNNING,
            default => PromotionStatus::ENDED,
        };
    }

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
