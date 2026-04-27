<?php

declare(strict_types=1);

namespace App\Http\Requests\Listing;

use App\Enums\MarketActivityType;
use App\Models\Country;
use App\Models\Currency;
use App\Rules\WithinVisitFeeBounds;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMarketActivityRequest extends FormRequest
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
            'type' => ['sometimes', 'string', Rule::in(array_column(MarketActivityType::cases(), 'value'))],
            'price' => ['sometimes', 'numeric', 'min:0'],
            'country_iso_code' => [
                'sometimes', 'string', 'size:2',
                Rule::exists('countries', 'iso_code')->where('is_active', true),
            ],
            'currency_iso_code' => [
                'sometimes', 'string', 'size:3',
                Rule::exists('currencies', 'iso_code')->where('is_active', true),
            ],
            'visit_fee' => [
                'sometimes', 'numeric',
                new WithinVisitFeeBounds(
                    $this->input('currency_iso_code') ?? $this->route('listing')?->currency?->iso_code,
                ),
            ],
            'available_from' => ['nullable', 'date'],
        ];
    }

    /**
     * Resolve ISO codes to internal IDs. Called by the controller after
     * validation passes.
     *
     * @return array<string, mixed>
     */
    public function resolved(): array
    {
        $data = $this->validated();

        if (isset($data['country_iso_code'])) {
            $country = Country::where('iso_code', strtoupper($data['country_iso_code']))->firstOrFail();
            $data['country_id'] = $country->id;
            unset($data['country_iso_code']);
        }

        if (isset($data['currency_iso_code'])) {
            $currency = Currency::where('iso_code', strtoupper($data['currency_iso_code']))->firstOrFail();
            $data['currency_id'] = $currency->id;
            unset($data['currency_iso_code']);
        }

        return $data;
    }
}
