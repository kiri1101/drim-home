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
 * @property int $user_id
 * @property string $score
 * @property int $total_reviews
 * @property string|null $avg_rating
 * @property int $disputes_won
 * @property int $disputes_lost
 * @property int $reports_against
 * @property Carbon|null $last_computed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable([
    'user_id',
    'score',
    'total_reviews',
    'avg_rating',
    'disputes_won',
    'disputes_lost',
    'reports_against',
    'last_computed_at',
])]
class TrustScore extends Model
{
    use HasFactory, HasUuid, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'score' => 'decimal:2',
            'avg_rating' => 'decimal:2',
            'last_computed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Check if the user has achieved "Trusted" badge status.
     */
    public function isTrusted(): bool
    {
        return (float) $this->score >= config('trust.gates.trusted_badge');
    }

    /**
     * Check if escrow protection is revoked due to low score.
     */
    public function isEscrowRevoked(): bool
    {
        return (float) $this->score < config('trust.gates.escrow_revoked');
    }

    /**
     * Check if listings should rank lower due to low trust.
     */
    public function hasRankPenalty(): bool
    {
        return (float) $this->score < config('trust.gates.rank_penalty');
    }
}
