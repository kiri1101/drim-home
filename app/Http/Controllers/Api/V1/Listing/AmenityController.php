<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Listing;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\AmenityCategoryResource;
use App\Models\AmenityCategory;
use App\Services\Listing\CatalogueCache;
use Dedoc\Scramble\Attributes\Endpoint;
use Illuminate\Http\JsonResponse;

class AmenityController extends Controller
{
    #[Endpoint(title: 'List amenity categories with their amenities')]
    public function index(CatalogueCache $catalogue): JsonResponse
    {
        return response()->json($catalogue->remember(CatalogueCache::REFERENCE, 'amenities', [], function (): array {
            $categories = AmenityCategory::query()
                ->where('is_active', true)
                ->with(['amenities' => fn ($q) => $q->where('is_active', true)->orderBy('name')])
                ->orderBy('name')
                ->get();

            return response()->json(['data' => AmenityCategoryResource::collection($categories)])->getData(true);
        }));
    }
}
