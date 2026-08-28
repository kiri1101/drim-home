<?php

declare(strict_types=1);

namespace App\Http\Requests\Notification;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StorePushSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The three values a browser's PushSubscription hands over.
     *
     * `endpoint` is unbounded by the spec and issued by the push service, so it
     * is validated as a URL rather than length-capped — a cap would reject a
     * legitimate device the day a service lengthened its format.
     *
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'endpoint' => ['required', 'url:https'],
            'public_key' => ['required', 'string', 'max:255'],
            'auth_token' => ['required', 'string', 'max:255'],
        ];
    }
}
