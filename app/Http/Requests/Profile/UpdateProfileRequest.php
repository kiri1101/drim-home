<?php

declare(strict_types=1);

namespace App\Http\Requests\Profile;

use App\Enums\ProfileActiveName;
use App\Enums\UserRole;
use App\Rules\NeighbourhoodReference;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'first_name' => ['sometimes', 'required', 'string', 'max:255'],
            'last_name' => ['sometimes', 'required', 'string', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'phone_code' => ['sometimes', 'nullable', 'string', 'max:10'],
            'username' => ['sometimes', 'nullable', 'string', 'min:3', 'max:50', 'regex:/^[A-Za-z0-9_.]+$/'],
            'active_name' => ['sometimes', 'required', 'string', Rule::in(array_column(ProfileActiveName::cases(), 'value'))],
            'business_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'business_mailing_address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'business_phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'business_phone_code' => ['sometimes', 'nullable', 'string', 'max:10'],
            'agency_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'zone_coverage' => ['sometimes', 'nullable', 'array'],
            'zone_coverage.*' => ['uuid', new NeighbourhoodReference],
            'zone_proposals' => ['sometimes', 'nullable', 'array', 'max:5'],
            'zone_proposals.*' => ['string', 'max:100'],
            'years_experience' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:80'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'tz' => ['sometimes', 'required', 'string', Rule::in(timezone_identifiers_list())],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $user = $this->user();

                $changedNames = array_filter(
                    ['first_name', 'last_name'],
                    fn (string $field): bool => $this->exists($field) && $this->input($field) !== $user->{$field},
                );

                if ($changedNames === [] || ! $user->hasRole(UserRole::Agent->value)) {
                    return;
                }

                $refusal = match (true) {
                    $user->isIdentityVerified() => __('Your identity is verified, so your name can no longer be changed.'),
                    $user->hasIdentityUnderReview() => __('Your documents are being reviewed, so your name cannot be changed for now.'),
                    default => null,
                };

                if ($refusal === null) {
                    return;
                }

                foreach ($changedNames as $field) {
                    $validator->errors()->add($field, $refusal);
                }
            },
        ];
    }
}
