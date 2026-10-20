<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Http\Requests\Concerns\NormalizesEmail;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            'zone_coverage' => ['required', 'array', 'min:1'],
            'zone_coverage.*' => ['required', 'string', 'max:255'],

            'country_iso_code' => [
                'nullable', 'string', 'size:2',
                Rule::exists('countries', 'iso_code')->where('is_active', true),
            ],
            'device_name' => ['nullable', 'string', 'max:255'],
            'referral_code' => ['nullable', 'string', 'size:8', 'exists:profiles,referral_code'],
        ];
    }
}
