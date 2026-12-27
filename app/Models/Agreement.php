<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AgreementAction;
use App\Enums\AgreementDocument;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[Fillable([
    'user_id',
    'document',
    'version',
    'action',
])]
class Agreement extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('A recorded agreement never changes: add a new one.'));
        static::deleting(fn (): never => throw new LogicException('A recorded agreement goes only with its account.'));
    }

    protected function casts(): array
    {
        return [
            'document' => AgreementDocument::class,
            'action' => AgreementAction::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
