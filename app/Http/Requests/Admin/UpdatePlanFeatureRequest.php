<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\Feature;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePlanFeatureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * `value` is required — unlike a platform setting, there is no "clear the
     * override" state here. Detaching a feature from a plan is a different
     * operation from setting its value, and nothing needs it yet.
     *
     * The rule itself comes from the feature's declared `value_type`, so a BOOL
     * feature cannot be handed a string and `max_active_listings` cannot be
     * handed anything but a whole number.
     *
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        /** @var Feature $feature */
        $feature = $this->route('feature');

        return [
            'value' => ['required', ...$feature->value_type->validationRule()],
        ];
    }
}
