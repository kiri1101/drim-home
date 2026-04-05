<?php

declare(strict_types=1);

namespace App\Http\Requests\Listing;

use App\Enums\MarketActivityType;
use App\Models\Property;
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
            'property_id' => [
                'required',
                'uuid',
                'exists:properties,uuid',
                function (string $attribute, mixed $value, \Closure $fail) {
                    $property = Property::where('uuid', $value)->first();
                    if ($property && $property->owner_id !== $this->user()->id) {
                        $fail('You can only create listings for your own properties.');
                    }
                },
            ],
            'type' => ['required', 'string', Rule::in(array_column(MarketActivityType::cases(), 'value'))],
            'price' => ['required', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'max:10'],
            'available_from' => ['nullable', 'date', 'after_or_equal:today'],
        ];
    }
}
