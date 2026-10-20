<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Http\Requests\Concerns\NormalizesEmail;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates user registration data.
 */
class RegisterRequest extends FormRequest
{
    use NormalizesEmail;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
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
            /*
             * `role` is gone (audit #25 [SEC-13]). It used to accept Renter or
             * Agent on this public endpoint, so anyone could self-declare as an
             * agent and publish listings to renters. The role is now decided by
             * which route was called, and agents sign up at /auth/register/agent.
             * A `role` key sent here is simply ignored — it never reaches the
             * service, which takes the role as a typed parameter.
             */
            // Optional override. When omitted, CountryInferenceService picks a
            // country from phone → IP → CM (default), and the response carries
            // requires_country_confirmation=true if the IP fallback fired.
            'country_iso_code' => [
                'nullable', 'string', 'size:2',
                Rule::exists('countries', 'iso_code')->where('is_active', true),
            ],
            'device_name' => ['nullable', 'string', 'max:255'],
            // Optional referral code from a friend. When valid and present, both
            // the inviter and the new user receive a referral grant.
            'referral_code' => ['nullable', 'string', 'size:8', 'exists:profiles,referral_code'],
        ];
    }
}
