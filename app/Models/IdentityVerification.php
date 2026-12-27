<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DocumentType;
use App\Enums\VerificationStatus;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'document_type',
    'document_number_hash',
    'document_path',
    'document_back_path',
    'selfie_path',
    'status',
    'rejection_reason',
    'reviewed_by',
    'reviewed_at',
    'attempt_number',
    'cooldown_until',
])]
class IdentityVerification extends Model
{
    use HasFactory, HasUuid, SoftDeletes;

    protected function casts(): array
    {
        return [
            'document_type' => DocumentType::class,
            'status' => VerificationStatus::class,
            'reviewed_at' => 'datetime',
            'cooldown_until' => 'datetime',
            'photos_due_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(VerificationAuditLog::class, 'verification_id');
    }
}
