<?php

declare(strict_types=1);

namespace App\Http\Requests\Profile;

use App\Enums\ProfileActiveName;
use App\Rules\NeighbourhoodReference;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Partial-update semantics: every field is `sometimes`, so a client may
     * PATCH any subset. status, country_id and referral_code are deliberately
     * absent — status is admin-only (moderation), country drives the listing
     * geo-fence, and the referral code is immutable.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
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
}
