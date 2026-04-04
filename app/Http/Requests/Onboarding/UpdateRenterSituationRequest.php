<?php

declare(strict_types=1);

namespace App\Http\Requests\Onboarding;

use App\Enums\RenterSituation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRenterSituationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'situation' => ['sometimes', 'required', 'string', Rule::in(array_column(RenterSituation::cases(), 'value'))],
            'searching_for' => ['nullable', 'string', 'max:255'],
            'current_city' => ['nullable', 'string', 'max:255'],
            'current_neighborhood' => ['nullable', 'string', 'max:255'],
            'current_property_type' => ['nullable', 'string', 'max:255'],
            'current_rent' => ['nullable', 'numeric', 'min:0'],
            'current_rent_currency' => ['nullable', 'string', 'max:10'],
            'extra_data' => ['nullable', 'array'],
        ];
    }
}
