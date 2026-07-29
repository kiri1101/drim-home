<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class RevokePublishingRequest extends FormRequest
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
            // Required: this reason is what the agent is told and what the audit
            // record carries. A revocation nobody can explain later is worse than
            // no revocation.
            'reason' => ['required', 'string', 'min:10', 'max:1000'],

            /*
             * Opt-in, default false. Leaving live listings up protects an agent who
             * turns out to be innocent; taking them down protects renters when the
             * listings themselves are what is suspected. Only the admin looking at
             * the case knows which risk is the live one, so it is their call per
             * action rather than a fixed policy.
             */
            'take_down_listings' => ['sometimes', 'boolean'],
        ];
    }
}
