<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DisputeOutcome;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'visit_id',
    'admin_id',
    'outcome',
    'notes',
    'resolved_at',
])]
class VisitDisputeResolution extends Model
{
    use HasFactory, HasUuid;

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
