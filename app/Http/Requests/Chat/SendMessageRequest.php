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
        $type = $this->input('type');

        $fileMimeTypes = match ($type) {
            MessageType::IMAGE->value => ['image/jpeg', 'image/png', 'image/webp', 'image/gif'],
            MessageType::VOICE_NOTE->value => ['audio/mpeg', 'audio/mp4', 'audio/ogg', 'audio/webm', 'audio/wav', 'audio/x-wav'],
            MessageType::FILE->value => ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'text/plain'],
            default => null,
        };

        $fileRules = ['required_if:type,image,file,voice_note', 'nullable', 'file', 'max:10240'];

        if ($fileMimeTypes !== null) {
            $fileRules[] = 'mimetypes:'.implode(',', $fileMimeTypes);
        }

        return [
            'type' => ['required', 'string', Rule::enum(MessageType::class)->except([MessageType::SYSTEM])],
            'body' => ['required_if:type,text', 'nullable', 'string', 'max:5000'],
            'file' => $fileRules,
        ];
    }
}
