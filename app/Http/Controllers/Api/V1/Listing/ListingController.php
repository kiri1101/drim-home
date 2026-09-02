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
use App\Services\Country\CountryInferenceService;
use App\Services\Listing\ListingQuotaService;
use App\Services\Listing\ListingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ListingController extends Controller
{
    public function __construct(
        private ListingService $listingService,
        private CountryInferenceService $countryInference,
        private ListingQuotaService $quota,
    ) {}

    /**
     * Lightweight pin data for map rendering (public).
     */
    public function map(MapListingRequest $request): JsonResponse
    {
        $result = $this->listingService->mapPins(
            $request->validated(),
            $this->resolveGeoFenceCountryId($request),
        );

        return response()->json($result);
    }

    /**
     * Browse active listings (public).
     */
    public function index(SearchListingRequest $request): JsonResponse
    {
        $listings = $this->listingService->search(
            $request->validated(),
            $this->resolveGeoFenceCountryId($request),
        );

        return response()->json(
            MarketActivityResource::collection($listings)->response()->getData(true),
        );
    }

    /**
     * Resolve the country_id that index() and map() should scope results to.
     *
     * Tier 1 — admin: returns null (no geo-fence, sees every country).
     * Tier 2 — authenticated non-admin: their profile.country_id.
     * Tier 3 — guest: country inferred from request IP via MaxMind, or null
     *          if the IP can't be resolved (no .mmdb, private IP, unknown range).
     *
     * The show() endpoint deliberately skips this check so cross-country share
     * links keep working; cross-country booking is blocked at the service layer.
     */
    private function resolveGeoFenceCountryId(Request $request): ?int
    {
        // Routes are public, so $request->user() is null even when a valid
        // bearer token is sent. Resolve the sanctum guard explicitly so
        // authenticated browsers still get the auth-tier geo-fence applied.
        $user = Auth::guard('sanctum')->user();

        if ($user !== null) {
            if ($user->hasRole('admin')) {
                return null;
            }

            $user->loadMissing('profile');

            return $user->profile?->country_id;
        }

        return $this->countryInference->inferFromIp($request->ip())?->id;
    }

    /**
     * Show a single listing (public, must be active).
     */
    public function show(MarketActivity $listing): JsonResponse
    {
        if ($listing->status !== MarketActivityStatus::ACTIVE) {
            abort(404);
        }

        $listing->load(['property.propertyType', 'property.location', 'property.amenities', 'property.media', 'user', 'media', 'currency', 'country']);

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
            ->with(['property.propertyType', 'property.location', 'media', 'currency', 'country'])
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
            $request->resolved(),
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
        $this->authorize('update', $listing);

        $listing = $this->listingService->update($listing, $request->resolved());

        return response()->json([
            'data' => new MarketActivityResource($listing),
        ]);
    }

    /**
     * Publish a draft listing.
     */
    public function publish(Request $request, MarketActivity $listing): JsonResponse
    {
        $this->authorize('publish', $listing);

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
        $this->authorize('archive', $listing);

        $listing = $this->listingService->archive($listing);

        return response()->json(array_filter([
            'data' => new MarketActivityResource($listing),

            /*
             * ⚠️ The warning that stops the ratchet being a trapdoor (#102).
             *
             * Changing the free allowance left existing agents above the new limit.
             * They are grandfathered — nothing sweeps them — but because a live
             * listing can only be edited by unpublishing it, republishing runs the
             * quota check and an over-limit agent loses that slot for good.
             *
             * That convergence is deliberate and gentle: driven by their own
             * choices, at their own pace. It stops being either if they find out
             * afterwards, at which point they experience it as the platform
             * confiscating a listing.
             */
            'meta' => $this->republishWarning($listing),
        ]));
    }

    /**
     * Delete a listing.
     */
    public function destroy(Request $request, MarketActivity $listing): JsonResponse
    {
        $this->authorize('delete', $listing);

        $this->listingService->delete($listing);

        return response()->json(null, 204);
    }

    /**
     * Whether this agent will be refused if they try to publish again, and why.
     *
     * Asked *after* the archive, so the count already reflects the slot just
     * freed: if they are still at or above the limit, that slot cannot come back.
     *
     * @return array{republish_blocked: bool, message: string}|null
     */
    private function republishWarning(MarketActivity $listing): ?array
    {
        $limit = $this->quota->limitFor($listing->user);

        if ($limit === -1) {
            return null;
        }

        $active = $this->quota->activeListingCount($listing->user);

        if ($active < $limit) {
            return null;
        }

        return [
            'republish_blocked' => true,
            'message' => "Your plan allows {$limit} active listings and you still have {$active}. "
                .'You will not be able to publish this listing again until you archive another one, or upgrade your plan.',
        ];
    }
}
