<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\Media;
use Illuminate\Http\Request;

class OwnPhotoResource extends MediaResource
{
    public function __construct(Media $photo, private ?array $found)
    {
        parent::__construct($photo);
    }

    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'problem' => $this->found['problem']->value ?? null,
            'duplicate_of' => $this->found['duplicate_of'] ?? null,
        ];
    }
}
