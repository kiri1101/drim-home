<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\Currency;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Currency
 */
class CurrencyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'iso_code' => $this->iso_code,
            'symbol' => $this->symbol,
            'decimal_places' => $this->decimal_places,
        ];
    }
}
