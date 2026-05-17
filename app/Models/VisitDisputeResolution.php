<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DisputeOutcome;
use App\Models\Concerns\HasUuid;
use Database\Factories\VisitDisputeResolutionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Append-only audit row for a single admin dispute resolution. Unique on
 * `visit_id` (one resolution per visit, ever) — there's no edit flow.
 *
 * @property int $id
 * @property string $uuid
 * @property int $visit_id
 * @property int $admin_id
 * @property DisputeOutcome $outcome
 * @property string|null $notes
 * @property Carbon $resolved_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'visit_id',
    'admin_id',
    'outcome',
    'notes',
    'resolved_at',
])]
class VisitDisputeResolution extends Model
{
    /** @use HasFactory<VisitDisputeResolutionFactory> */
    use HasFactory, HasUuid;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'outcome' => DisputeOutcome::class,
            'resolved_at' => 'datetime',
        ];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }
}
