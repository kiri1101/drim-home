<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'is_active' => ['sometimes', 'boolean'],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'ends_at' => ['sometimes', 'nullable', 'date', 'after_or_equal:starts_at'],
            'config' => ['sometimes', 'array:grant_until_campaign_end,days_from_signup,days,days_inviter,days_invitee'],
            'config.grant_until_campaign_end' => ['boolean'],
            'config.days_from_signup' => ['integer', 'min:1', 'max:3650'],
            'config.days' => ['integer', 'min:1', 'max:3650'],
            'config.days_inviter' => ['integer', 'min:1', 'max:3650'],
            'config.days_invitee' => ['integer', 'min:1', 'max:3650'],
        ];
    }
}
