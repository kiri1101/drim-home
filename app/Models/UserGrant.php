<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\GrantSource;
use App\Models\Concerns\HasUuid;
use Database\Factories\UserGrantFactory;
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
 * @property int $plan_id
 * @property int|null $campaign_id
 * @property GrantSource $source
 * @property Carbon $granted_at
 * @property Carbon $expires_at
 * @property string|null $reason
 * @property int|null $granted_by
 * @property int|null $inviter_id
 * @property int|null $referred_user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable([
    'user_id',
    'plan_id',
    'campaign_id',
    'source',
    'granted_at',
    'expires_at',
    'reason',
    'granted_by',
    'inviter_id',
    'referred_user_id',
])]
class UserGrant extends Model
{
    /** @use HasFactory<UserGrantFactory> */
    use HasFactory, HasUuid, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => GrantSource::class,
            'granted_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(PromotionalCampaign::class, 'campaign_id');
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inviter_id');
    }

    public function referredUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_user_id');
    }

    public function isActive(?Carbon $at = null): bool
    {
        $at ??= Carbon::now();

        return $this->expires_at->greaterThan($at);
    }
}
