<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CurrencyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'iso_code' => $this->iso_code,
            'symbol' => $this->symbol,
            'decimal_places' => $this->decimal_places,
        ];
    }
}
