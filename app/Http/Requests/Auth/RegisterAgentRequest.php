<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Http\Requests\Concerns\NormalizesEmail;
use App\Http\Requests\Concerns\ValidatesAgreements;
use App\Rules\NeighbourhoodReference;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class RegisterAgentRequest extends FormRequest
{
    use NormalizesEmail, ValidatesAgreements;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:20'],
            'phone_code' => ['nullable', 'string', 'max:10'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],

            'agency_name' => ['required', 'string', 'max:255'],

            'zone_coverage' => ['sometimes', 'array'],
            'zone_coverage.*' => ['uuid', new NeighbourhoodReference],
            'zone_proposals' => ['sometimes', 'array', 'max:5'],
            'zone_proposals.*' => ['string', 'max:100'],

            'country_iso_code' => [
                'nullable', 'string', 'size:2',
                Rule::exists('countries', 'iso_code')->where('is_active', true),
            ],
            'device_name' => ['nullable', 'string', 'max:255'],
            'referral_code' => ['nullable', 'string', 'size:8', 'exists:profiles,referral_code'],
            ...$this->agreementRules((bool) config('agreements.required')),
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $areas = count((array) $this->input('zone_coverage', [])) + count((array) $this->input('zone_proposals', []));

                if ($areas === 0) {
                    $validator->errors()->add('zone_coverage', __('validation.custom.zone_coverage.at_least_one_area'));
                }
            },
        ];
    }
}
