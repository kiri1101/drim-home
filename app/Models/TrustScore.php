<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'user_id',
    'score',
    'total_reviews',
    'avg_rating',
    'disputes_won',
    'disputes_lost',
    'reports_against',
    'no_show_count',
    'last_computed_at',
])]
class TrustScore extends Model
{
    use HasFactory, HasUuid, SoftDeletes;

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

    public function isTrusted(): bool
    {
        return (float) $this->score >= config('trust.gates.trusted_badge');
    }

    public function hasRankPenalty(): bool
    {
        return (float) $this->score < config('trust.gates.rank_penalty');
    }
}
