<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use Illuminate\Support\Str;

/**
 * Auto-generates a UUID on model creation and uses it for route model binding.
 *
 * Keeps integer `id` as internal PK for joins/FKs — only `uuid` is exposed externally.
 */
trait HasUuid
{
    public static function bootHasUuid(): void
    {
        static::creating(function (self $model): void {
            if (empty($model->uuid)) {
                $model->uuid = Str::uuid()->toString();
            }
        });
    }

    /**
     * Use uuid for route model binding instead of id.
     */
    public function getRouteKeyName(): string
    {
        return 'uuid';
    }
}
