<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SettingValueType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'key',
    'value',
    'value_type',
    'description',
])]
class PlatformSetting extends Model
{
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

    public function castValue(): int|float|bool|string|null
    {
        return $this->value === null ? null : $this->value_type->cast($this->value);
    }
}
