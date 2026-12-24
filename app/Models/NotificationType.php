<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\NotificationCategory;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
