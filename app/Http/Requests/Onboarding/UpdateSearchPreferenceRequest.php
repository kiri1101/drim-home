<?php

declare(strict_types=1);

namespace App\Http\Requests\Onboarding;

use App\Enums\SearchUrgency;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSearchPreferenceRequest extends FormRequest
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
            'property_type_id' => ['nullable', 'integer', 'exists:property_types,id'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'min_price' => ['nullable', 'numeric', 'min:0'],
            'max_price' => ['nullable', 'numeric', 'min:0', 'gte:min_price'],
            'min_rooms' => ['nullable', 'integer', 'min:1', 'max:255'],
            'is_furnished' => ['nullable', 'boolean'],
            'urgency' => ['nullable', 'string', Rule::in(array_column(SearchUrgency::cases(), 'value'))],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
