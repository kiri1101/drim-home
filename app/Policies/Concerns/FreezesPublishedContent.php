<?php

declare(strict_types=1);

namespace App\Policies\Concerns;

use App\Models\Property;
use Illuminate\Auth\Access\Response;

trait FreezesPublishedContent
{
    protected function propertyIsLive(?Property $property): bool
    {
        return $property !== null && $property->isLive();
    }

    public static function deniedBecausePublished(string $what): Response
    {
        return Response::deny(
            "This {$what} is live and cannot be changed. Unpublish the listing first, make your changes, then publish it again.",
            'CONTENT_IS_PUBLISHED',
        );
    }
}
