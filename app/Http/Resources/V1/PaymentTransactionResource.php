<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\PaymentTransaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PaymentTransaction
 */
class PaymentTransactionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->resource->loadMissing('currency');

        return [
            'id' => $this->uuid,
            'gateway' => $this->gateway,
            'amount' => $this->amount,
            'currency' => new CurrencyResource($this->currency),
            'payment_method' => $this->payment_method?->value,
            'payment_method_label' => $this->payment_method?->label(),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'created_at' => $this->created_at,
        ];
    }
}
