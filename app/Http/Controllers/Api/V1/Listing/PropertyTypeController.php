<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Listing;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\PropertyTypeResource;
use App\Models\PropertyType;
use App\Services\Listing\CatalogueCache;
use Dedoc\Scramble\Attributes\Endpoint;
use Illuminate\Http\JsonResponse;

class PropertyTypeController extends Controller
{
    #[Endpoint(title: 'List all property types')]
    public function index(CatalogueCache $catalogue): JsonResponse
    {
        return response()->json($catalogue->remember(
            CatalogueCache::REFERENCE,
            'property-types',
            [],
            fn (): array => response()->json([
                'data' => PropertyTypeResource::collection(PropertyType::orderBy('name')->get()),
            ])->getData(true),
        ));
    }
}
