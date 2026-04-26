<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Payload posted by the Nuxt callback page after the OAuth provider redirects
 * back. The `user` array carries Apple's form_post fields (Apple omits them
 * from subsequent token-exchange calls), other providers may send it empty.
 */
class SocialCallbackRequest extends FormRequest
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
            'code' => ['required', 'string', 'max:2048'],
            'state' => ['required', 'string', 'max:4096'],
            'device_name' => ['nullable', 'string', 'max:255'],
            'user' => ['nullable', 'array'],
            'user.email' => ['nullable', 'email'],
            'user.name' => ['nullable', 'array'],
            'user.name.firstName' => ['nullable', 'string', 'max:255'],
            'user.name.lastName' => ['nullable', 'string', 'max:255'],
        ];
    }
}
