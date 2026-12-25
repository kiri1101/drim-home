<?php

declare(strict_types=1);

namespace App\Http\Requests\Listing;

use App\Enums\MarketActivityStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MyListingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'array', 'max:5'],
            'status.*' => ['string', Rule::enum(MarketActivityStatus::class)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
