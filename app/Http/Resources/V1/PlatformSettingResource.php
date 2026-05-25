<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\PlatformSetting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Admin view of a tunable platform setting. Exposes both the raw override
 * (`value`, null when unset) and the `effective_value` that the app actually
 * reads (override when set, config default otherwise) so the UI can show what
 * is in force and whether it differs from the shipped default.
 *
 * @mixin PlatformSetting
 */
class PlatformSettingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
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
