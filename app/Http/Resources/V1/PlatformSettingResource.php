<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PlatformSettingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'key' => $this->key,
            'value' => $this->castValue(),
            'effective_value' => platform_setting($this->key),
            'is_overridden' => $this->value !== null,
            'value_type' => [
                'value' => $this->value_type->value,
                'label' => $this->value_type->label(),
            ],
            'description' => $this->description,
            'updated_at' => $this->updated_at,
        ];
    }
}
