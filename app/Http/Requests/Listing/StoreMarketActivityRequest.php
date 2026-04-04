<?php

declare(strict_types=1);

namespace App\Http\Requests\Listing;

use App\Enums\MarketActivityType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMarketActivityRequest extends FormRequest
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
            'property_id' => ['required', 'integer', 'exists:properties,id'],
            'type' => ['required', 'string', Rule::in(array_column(MarketActivityType::cases(), 'value'))],
            'price' => ['required', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'max:10'],
            'available_from' => ['nullable', 'date', 'after_or_equal:today'],
        ];
    }
}
