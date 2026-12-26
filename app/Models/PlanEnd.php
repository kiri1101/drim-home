<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PlanEndKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'campaign_id',
    'kind',
    'name',
    'comes_down_on',
    'reminded_days',
    'kept_count',
    'drafted_count',
    'closed_at',
])]
class PlanEnd extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'kind' => PlanEndKind::class,
            'comes_down_on' => 'date:Y-m-d',
            'closed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
