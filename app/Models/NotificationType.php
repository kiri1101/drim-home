<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\NotificationCategory;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Registry row for one emittable notification type. `key` mirrors the
 * Notification's databaseType() slug.
 *
 * @property int $id
 * @property string $uuid
 * @property string $key
 * @property string $name
 * @property string|null $description
 * @property NotificationCategory $category
 * @property array<int, string> $default_channels
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'key',
    'name',
    'description',
    'category',
    'default_channels',
    'is_active',
])]
class NotificationType extends Model
{
    use HasUuid;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => NotificationCategory::class,
            'default_channels' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function preferences(): HasMany
    {
        return $this->hasMany(UserNotificationPreference::class);
    }
}
