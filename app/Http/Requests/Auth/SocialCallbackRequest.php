<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class SocialCallbackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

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
