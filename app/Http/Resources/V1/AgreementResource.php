<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AgreementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'document' => $this->document->value,
            'version' => $this->version,
            'action' => $this->action->value,
            'at' => $this->created_at,
        ];
    }
}
