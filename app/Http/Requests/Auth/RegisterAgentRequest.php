<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Http\Requests\Concerns\NormalizesEmail;
use App\Rules\NeighbourhoodReference;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Agent signup. Separate from {@see RegisterRequest} so the two funnels can
 * diverge — agents already carry business fields renters do not, and role-specific
 * requirements can land here without widening the renter payload.
 *
 * Note there is no `role` field. The route decides the role; see audit #25.
 */
class RegisterAgentRequest extends FormRequest
{
    use NormalizesEmail;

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
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:20'],
            'phone_code' => ['nullable', 'string', 'max:10'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],

            // Business identity, required at signup: an agent with no agency name
            // and no declared coverage is not reviewable, and slice 4's admin
            // approval screen reads exactly these alongside the ID images.
            'agency_name' => ['required', 'string', 'max:255'],

            // Picked from the reviewed list (#167); a place it lacks goes in the
            // proposals, and between the two at least one area is required.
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
        ];
    }

    /**
     * An agent with no area at all isn't reviewable: at least one picked
     * neighbourhood or one proposal. Reported on `zone_coverage`, the field the
     * agent fills first.
     *
     * @return list<callable(Validator): void>
     */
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
