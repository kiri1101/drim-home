<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Listing;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\SavedListingResource;
use App\Models\MarketActivity;
use App\Services\Listing\ListingService;
use Dedoc\Scramble\Attributes\Endpoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SavedListingController extends Controller
{
    public function __construct(
        private ListingService $listingService,
    ) {}

    #[Endpoint(title: 'List the authenticated user\'s saved listings')]
    public function index(Request $request): JsonResponse
    {
        $savedListings = $request->user()
            ->savedListings()
            ->with([
                'marketActivity.property.propertyType',
                'marketActivity.property.location',
                'marketActivity.property.media',
                'marketActivity.currency',
                'marketActivity.country',
            ])
            ->latest()
            ->paginate(min($request->integer('per_page', 15), 100));

        return response()->json(
            SavedListingResource::collection($savedListings)->response()->getData(true),
        );
    }

    #[Endpoint(title: 'Save a listing')]
    public function store(Request $request, MarketActivity $listing): JsonResponse
    {
        $savedListing = $this->listingService->saveListing($request->user(), $listing);

        return response()->json([
            'data' => new SavedListingResource($savedListing->load('marketActivity')),
        ], 201);
    }

    #[Endpoint(title: 'Unsave a listing')]
    public function destroy(Request $request, MarketActivity $listing): JsonResponse
    {
        $this->listingService->unsaveListing($request->user(), $listing);

        return response()->json(null, 204);
    }
}
