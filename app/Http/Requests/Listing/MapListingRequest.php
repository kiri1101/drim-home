<?php

declare(strict_types=1);

namespace App\Http\Requests\Listing;

use App\Enums\MarketActivityType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MapListingRequest extends FormRequest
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
            'bounds' => ['nullable', 'string', 'regex:/^-?\d+\.?\d*,-?\d+\.?\d*,-?\d+\.?\d*,-?\d+\.?\d*$/'],
            'type' => ['nullable', 'string', Rule::in(array_column(MarketActivityType::cases(), 'value'))],
            'property_type_id' => ['nullable', 'uuid', 'exists:property_types,uuid'],
            'min_price' => ['nullable', 'numeric', 'min:0'],
            /*
             * `gte:<field>` fails when <field> is absent, so a bare upper
             * bound — "under 100 000 FCFA" — was rejected (#185). Compare only
             * when the lower bound is present.
             */
            'max_price' => ['nullable', 'numeric', 'min:0', Rule::when($this->filled('min_price'), ['gte:min_price'])],
            'min_bedrooms' => ['nullable', 'integer', 'min:0'],
            'is_furnished' => ['nullable', 'boolean'],
            'amenity_ids' => ['nullable', 'array'],
            'amenity_ids.*' => ['uuid', 'exists:amenities,uuid'],
        ];
    }
}
