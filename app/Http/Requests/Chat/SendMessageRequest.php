<?php

declare(strict_types=1);

namespace App\Http\Requests\Chat;

use App\Enums\MessageType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SendMessageRequest extends FormRequest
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
            'type' => ['required', 'string', Rule::enum(MessageType::class)->except([MessageType::SYSTEM])],
            'body' => ['required_if:type,text', 'nullable', 'string', 'max:5000'],
            'file' => ['required_if:type,image,file,voice_note', 'nullable', 'file', 'max:10240'],
        ];
    }
}
