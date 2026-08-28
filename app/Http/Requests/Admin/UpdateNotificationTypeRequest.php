<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\NotificationCategory;
use App\Enums\NotificationChannel;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateNotificationTypeRequest extends FormRequest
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
            'is_active' => ['sometimes', 'boolean'],
            'name' => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'category' => ['sometimes', Rule::enum(NotificationCategory::class)],

            /*
             * The column existed since Phase 12.5 and nothing could write it.
             * Now that `via()` reads it, editing this is how push or email gets
             * enabled on a type — a config change rather than a deploy.
             *
             * Closed vocabulary: an unrecognised channel would be accepted,
             * stored, then silently dropped at delivery, producing a type that
             * looks configured and sends nothing.
             *
             * An empty array is allowed. Switching every channel off is a real
             * decision, and distinct from muting the type entirely.
             */
            'default_channels' => ['sometimes', 'array'],
            'default_channels.*' => ['string', Rule::in(NotificationChannel::values())],
        ];
    }
}
