<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\NotificationCategory;
use App\Enums\NotificationChannel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateNotificationTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'is_active' => ['sometimes', 'boolean'],
            'name' => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'category' => ['sometimes', Rule::enum(NotificationCategory::class)],

            'default_channels' => ['sometimes', 'array'],
            'default_channels.*' => ['string', Rule::in(NotificationChannel::values())],
        ];
    }
}
