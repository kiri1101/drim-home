<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Listing;

use App\Enums\MarketActivityStatus;
use App\Http\Controllers\Concerns\ResolvesGeoFence;
use App\Http\Controllers\Controller;
use App\Http\Requests\Listing\MapListingRequest;
use App\Http\Requests\Listing\SearchListingRequest;
use App\Http\Requests\Listing\StoreMarketActivityRequest;
use App\Http\Requests\Listing\UpdateMarketActivityRequest;
use App\Http\Resources\V1\MarketActivityResource;
use App\Models\MarketActivity;
use App\Services\Country\CountryInferenceService;
use App\Services\Listing\CatalogueCache;
use App\Services\Listing\ListingQuotaService;
use App\Services\Listing\ListingService;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;

class ListingController extends Controller
{
    use ResolvesGeoFence;

    public function __construct(
        private ListingService $listingService,
        private CountryInferenceService $countryInference,
        private ListingQuotaService $quota,
        private CatalogueCache $catalogue,
    ) {}

    /**
     * Lightweight pin data for map rendering (public).
     *
     * Cached per filter set and fenced country. The JSON round trip turns the
     * pins, which carry a resolved MediaResource, into plain arrays: the only
     * values the cache may hold.
     */
    public function map(MapListingRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $countryId = $this->resolveGeoFenceCountryId($request, $this->countryInference);

        return response()->json($this->catalogue->remember(
            CatalogueCache::LISTINGS,
            'map',
            ['filters' => $filters, 'country' => $countryId],
            fn (): array => response()->json($this->listingService->mapPins($filters, $countryId))->getData(true),
        ));
    }

    /**
     * Browse active listings (public).
     *
     * The first `catalogue.cache.max_page` pages are cached per filter set,
     * page and fenced country. Deeper pages are rare and stay uncached, which
     * bounds how many entries one search can create. The page is resolved the
     * way the paginator resolves it, so `?page=abc` and `?page=1` share an entry.
     */
    public function index(SearchListingRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $countryId = $this->resolveGeoFenceCountryId($request, $this->countryInference);
        $page = Paginator::resolveCurrentPage();
        $search = fn (): array => MarketActivityResource::collection(
            $this->listingService->search($filters, $countryId),
        )->response()->getData(true);

        if ($page > (int) config('catalogue.cache.max_page')) {
            return response()->json($search());
        }

        return response()->json($this->catalogue->remember(
            CatalogueCache::LISTINGS,
            'search',
            ['filters' => $filters, 'country' => $countryId, 'page' => $page],
            $search,
        ));
    }

    /**
     * Show a single listing (public, must be active).
     *
     * Cached per listing. The route binding still loads the row on every
     * request, so a listing that leaves ACTIVE answers 404 at once, even while
     * its payload is cached.
     *
     * Every collection here is ordered explicitly, because without an ORDER BY
     * PostgreSQL returns rows in whatever order the plan produces — which can
     * change with table size, so a gallery or amenity list captured at 50 rows
     * could reorder at 5,000. Galleries lead with the agent's chosen cover
     * (`is_primary`), then follow their display position, with `id` as the final
     * tiebreaker; concealed rows are moderated images and never ship (#113).
     *
     * The ordering lives in these load closures rather than on
     * `Property::media()`: an ordered relation breaks a plain `->count()` on it
     * under PostgreSQL ("must appear in the GROUP BY clause").
     *
     * The agent's profile is loaded so the agent card can show the agency and
     * avatar; without it PublicUserResource omits `profile` entirely.
     */
    public function show(MarketActivity $listing): JsonResponse
    {
        if ($listing->status !== MarketActivityStatus::ACTIVE) {
            abort(404);
        }

        return response()->json($this->catalogue->remember(
            CatalogueCache::LISTINGS,
            'listing',
            ['id' => $listing->id],
            function () use ($listing): array {
                $visibleInDisplayOrder = fn (MorphMany $media): MorphMany => $media
                    ->whereNull('concealed_at')
                    ->orderByDesc('is_primary')
                    ->orderBy('order')
                    ->orderBy('id');

                $listing->load([
                    'property.propertyType',
                    'property.location',
                    'property.amenities' => fn (BelongsToMany $amenities): BelongsToMany => $amenities->orderBy('amenities.name'),
                    'property.media' => $visibleInDisplayOrder,
                    'user.trustScore',
                    'user.profile.avatarMedia',
                    'user.profile.country',
                    'media' => $visibleInDisplayOrder,
                    'currency',
                    'country',
                ]);

                return response()->json(['data' => new MarketActivityResource($listing)])->getData(true);
            },
        ));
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
     * Mark a live listing rented or sold (#53). Which one follows from the
     * listing's type, so a rental cannot be marked sold.
     */
    public function conclude(Request $request, MarketActivity $listing): JsonResponse
    {
        $this->authorize('conclude', $listing);

        $listing = $this->listingService->conclude($listing);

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
