<?php

declare(strict_types=1);

namespace App\Http\Requests\Listing;

use App\Enums\MarketActivityType;
use App\Models\Country;
use App\Models\Currency;
use App\Models\Property;
use App\Rules\WithinVisitFeeBounds;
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
     * Pre-fill country/currency defaults from the authenticated agent's profile
     * when the client didn't supply them. This keeps the API ergonomic in the
     * single-currency CEMAC launch while still validating overrides.
     */
    protected function prepareForValidation(): void
    {
        $user = $this->user();
        $user?->loadMissing('profile.country.defaultCurrency');

        $defaults = [];

        if (! $this->filled('country_iso_code') && $user?->profile?->country) {
            $defaults['country_iso_code'] = $user->profile->country->iso_code;
        }

        if (! $this->filled('currency_iso_code')) {
            $defaultCurrency = $user?->profile?->country?->defaultCurrency;
            if ($defaultCurrency) {
                $defaults['currency_iso_code'] = $defaultCurrency->iso_code;
            }
        }

        if ($defaults) {
            $this->merge($defaults);
        }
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
            'country_iso_code' => [
                'required', 'string', 'size:2',
                Rule::exists('countries', 'iso_code')->where('is_active', true),
            ],
            'currency_iso_code' => [
                'required', 'string', 'size:3',
                Rule::exists('currencies', 'iso_code')->where('is_active', true),
            ],
            'visit_fee' => ['required', 'numeric', new WithinVisitFeeBounds($this->input('currency_iso_code'))],
            'available_from' => ['nullable', 'date', 'after_or_equal:today'],
        ];
    }

    /**
     * Resolve ISO codes to internal IDs. Called by the controller/service
     * after validation passes, so domain code never sees raw ISO codes.
     *
     * @return array<string, mixed>
     */
    public function resolved(): array
    {
        $data = $this->validated();

        $country = Country::where('iso_code', strtoupper($data['country_iso_code']))->firstOrFail();
        $currency = Currency::where('iso_code', strtoupper($data['currency_iso_code']))->firstOrFail();

        $data['country_id'] = $country->id;
        $data['currency_id'] = $currency->id;

        unset($data['country_iso_code'], $data['currency_iso_code']);

        return $data;
    }
}
