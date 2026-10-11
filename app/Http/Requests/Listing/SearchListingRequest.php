<?php

declare(strict_types=1);

namespace App\Http\Requests\Listing;

use App\Enums\MarketActivityType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SearchListingRequest extends FormRequest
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
            'type' => ['nullable', 'string', Rule::in(array_column(MarketActivityType::cases(), 'value'))],
            'location_id' => ['nullable', 'uuid', 'exists:locations,uuid'],
            'property_type_id' => ['nullable', 'uuid', 'exists:property_types,uuid'],
            'min_price' => ['nullable', 'numeric', 'min:0'],
            /*
             * `gte:<field>` fails when <field> is absent, so a bare upper
             * bound — "under 100 000 FCFA" — was rejected (#185). Compare only
             * when the lower bound is present.
             */
            'max_price' => ['nullable', 'numeric', 'min:0', Rule::when($this->filled('min_price'), ['gte:min_price'])],
            'min_bedrooms' => ['nullable', 'integer', 'min:0'],
            /*
             * `gte:<field>` fails when <field> is absent, so a bare upper
             * bound — "under 100 000 FCFA" — was rejected (#185). Compare only
             * when the lower bound is present.
             */
            'max_bedrooms' => ['nullable', 'integer', 'min:0', Rule::when($this->filled('min_bedrooms'), ['gte:min_bedrooms'])],
            'is_furnished' => ['nullable', 'boolean'],
            'amenity_ids' => ['nullable', 'array'],
            'amenity_ids.*' => ['uuid', 'exists:amenities,uuid'],
            'sort_by' => ['nullable', 'string', Rule::in(['price', 'created_at', 'available_from'])],
            'sort_direction' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ];
    }
}
