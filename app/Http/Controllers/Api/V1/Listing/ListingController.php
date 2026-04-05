<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Listing;

use App\Enums\MarketActivityStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Listing\MapListingRequest;
use App\Http\Requests\Listing\SearchListingRequest;
use App\Http\Requests\Listing\StoreMarketActivityRequest;
use App\Http\Requests\Listing\UpdateMarketActivityRequest;
use App\Http\Resources\V1\MarketActivityResource;
use App\Models\MarketActivity;
use App\Services\Listing\ListingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ListingController extends Controller
{
    public function __construct(
        private ListingService $listingService,
    ) {}

    /**
     * Lightweight pin data for map rendering (public).
     */
    public function map(MapListingRequest $request): JsonResponse
    {
        $result = $this->listingService->mapPins($request->validated());

        return response()->json($result);
    }

    /**
     * Browse active listings (public).
     */
    public function index(SearchListingRequest $request): JsonResponse
    {
        $listings = $this->listingService->search($request->validated());

        return response()->json(
            MarketActivityResource::collection($listings)->response()->getData(true),
        );
    }

    /**
     * Show a single listing (public, must be active).
     */
    public function show(MarketActivity $listing): JsonResponse
    {
        if ($listing->status !== MarketActivityStatus::ACTIVE) {
            abort(404);
        }

        $listing->load(['property.propertyType', 'property.location', 'property.amenities', 'property.media', 'user', 'media']);

        return response()->json([
            'data' => new MarketActivityResource($listing),
        ]);
    }

    /**
     * List the authenticated agent's listings.
     */
    public function myListings(Request $request): JsonResponse
    {
        $listings = $request->user()
            ->marketActivities()
            ->with(['property.propertyType', 'property.location', 'media'])
            ->latest()
            ->paginate(min($request->integer('per_page', 15), 100));

        return response()->json(
            MarketActivityResource::collection($listings)->response()->getData(true),
        );
    }

    /**
     * Create a new listing (draft).
     */
    public function store(StoreMarketActivityRequest $request): JsonResponse
    {
        $listing = $this->listingService->store(
            $request->user(),
            $request->validated(),
        );

        return response()->json([
            'data' => new MarketActivityResource($listing),
        ], 201);
    }

    /**
     * Update a listing.
     */
    public function update(UpdateMarketActivityRequest $request, MarketActivity $listing): JsonResponse
    {
        if ($listing->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $listing = $this->listingService->update($listing, $request->validated());

        return response()->json([
            'data' => new MarketActivityResource($listing),
        ]);
    }

    /**
     * Publish a draft listing.
     */
    public function publish(Request $request, MarketActivity $listing): JsonResponse
    {
        if ($listing->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $listing = $this->listingService->publish($listing);

        return response()->json([
            'data' => new MarketActivityResource($listing),
        ]);
    }

    /**
     * Archive a listing.
     */
    public function archive(Request $request, MarketActivity $listing): JsonResponse
    {
        if ($listing->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $listing = $this->listingService->archive($listing);

        return response()->json([
            'data' => new MarketActivityResource($listing),
        ]);
    }

    /**
     * Delete a listing.
     */
    public function destroy(Request $request, MarketActivity $listing): JsonResponse
    {
        if ($listing->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $this->listingService->delete($listing);

        return response()->json(null, 204);
    }
}
