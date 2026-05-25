<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\PlatformSetting;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePlatformSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * `value` must be present (so the intent is explicit) but may be null to
     * clear the override and revert to the config default. When non-null it is
     * validated against the setting's declared value_type.
     *
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        /** @var PlatformSetting $setting */
        $setting = $this->route('platformSetting');

        return [
            'value' => ['present', 'nullable', $setting->value_type->validationRule()],
        ];
    }
}
