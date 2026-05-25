<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SettingValueType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A single admin-tunable platform value. `key` mirrors a config dot-path; a null
 * `value` means no override is set and {@see platform_setting()} falls back to
 * config. The public identifier is `key` (stable + human-readable), so the model
 * binds by `key` rather than an opaque id/uuid.
 *
 * @property int $id
 * @property string $key
 * @property string|null $value
 * @property SettingValueType $value_type
 * @property string|null $description
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'key',
    'value',
    'value_type',
    'description',
])]
class PlatformSetting extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value_type' => SettingValueType::class,
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'key';
    }

    /**
     * The override cast to its native type, or null when no override is set.
     */
    public function castValue(): int|float|bool|string|null
    {
        return $this->value === null ? null : $this->value_type->cast($this->value);
    }
}
