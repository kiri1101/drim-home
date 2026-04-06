<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\VerificationAction;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $uuid
 * @property int $verification_id
 * @property int|null $performed_by
 * @property VerificationAction $action
 * @property string|null $notes
 * @property string|null $ip_address
 * @property Carbon|null $created_at
 */
#[Fillable([
    'verification_id',
    'performed_by',
    'action',
    'notes',
    'ip_address',
])]
class VerificationAuditLog extends Model
{
    use HasUuid;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => VerificationAction::class,
        ];
    }

    public function verification(): BelongsTo
    {
        return $this->belongsTo(IdentityVerification::class, 'verification_id');
    }

    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }
}
