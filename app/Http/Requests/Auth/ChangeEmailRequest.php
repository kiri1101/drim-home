<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Http\Requests\Concerns\NormalizesEmail;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangeEmailRequest extends FormRequest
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
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],

            /*
             * Re-authentication. Required only when the account has a password —
             * social-only accounts have none (see the SEC-9 constant-hash fix), and
             * `current_password` would reject them with a confusing message. The
             * service rejects those with EMAIL_CHANGE_REQUIRES_PASSWORD instead, so
             * the reason reaches the client intact.
             */
            'password' => [
                Rule::requiredIf(fn (): bool => $this->user()->password !== null),
                'current_password',
            ],
        ];
    }
}
