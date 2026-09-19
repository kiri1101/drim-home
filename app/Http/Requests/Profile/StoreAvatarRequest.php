<?php

declare(strict_types=1);

namespace App\Http\Requests\Profile;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreAvatarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Images only, and smaller than a listing photo: an avatar is rendered at a
     * few hundred pixels, so a 50MB allowance would only ever be storage spent
     * on something nobody sees. `mimes` and `mimetypes` together, as the upload
     * rules elsewhere do — the extension and the sniffed type must agree.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'avatar' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:5120'],
        ];
    }
}
