<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\Wallet;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Wallet
 */
class WalletResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->resource->loadMissing('currency');

        return [
            'id' => $this->uuid,
            'balance' => $this->balance,
            'currency' => new CurrencyResource($this->currency),
            'is_frozen' => $this->is_frozen,
            'created_at' => $this->created_at,
        ];
    }
}
