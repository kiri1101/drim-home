<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MediaType;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $uuid
 * @property string $mediable_type
 * @property int $mediable_id
 * @property MediaType $type
 * @property string $url
 * @property string|null $mime_type
 * @property int|null $size
 * @property string|null $alt_text
 * @property bool $is_primary
 * @property int $order
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[
    Fillable([
        'mediable_type',
        'mediable_id',
        'type',
        'url',
        'mime_type',
        'size',
        'alt_text',
        'is_primary',
        'order',
    ])
]
class Media extends Model
{
    use HasFactory, HasUuid;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => MediaType::class,
            'is_primary' => 'boolean',
        ];
    }

    public function mediable(): MorphTo
    {
        return $this->morphTo();
    }
}
