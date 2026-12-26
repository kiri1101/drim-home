<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Listing;

use App\Enums\MarketActivityStatus;
use App\Http\Controllers\Concerns\ResolvesGeoFence;
use App\Http\Controllers\Controller;
use App\Http\Requests\Listing\KeepListingsRequest;
use App\Http\Requests\Listing\MapListingRequest;
use App\Http\Requests\Listing\MyListingsRequest;
use App\Http\Requests\Listing\SearchListingRequest;
use App\Http\Requests\Listing\StoreMarketActivityRequest;
use App\Http\Requests\Listing\UpdateMarketActivityRequest;
use App\Http\Resources\V1\MarketActivityResource;
use App\Http\Resources\V1\OwnListingResource;
use App\Models\MarketActivity;
use App\Services\Country\CountryInferenceService;
use App\Services\Listing\CatalogueCache;
use App\Services\Listing\KeptListingsService;
use App\Services\Listing\ListingQuotaService;
use App\Services\Listing\ListingService;
use App\Services\Listing\LiveListingRanking;
use Dedoc\Scramble\Attributes\Endpoint;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;

class ListingController extends Controller
{
    use ResolvesGeoFence;

    private const OWN_RELATIONS = ['property.propertyType', 'property.location', 'property.media', 'media', 'currency', 'country'];

    public function __construct(
        private ListingService $listingService,
        private CountryInferenceService $countryInference,
        private ListingQuotaService $quota,
        private CatalogueCache $catalogue,
        private KeptListingsService $kept,
        private LiveListingRanking $ranking,
    ) {}

    #[Endpoint(title: 'List map pins for active listings')]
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

    #[Endpoint(title: 'Browse active listings')]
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

    #[Endpoint(title: 'Show an active listing')]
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
                    'property' => fn (BelongsTo $property): BelongsTo => $property->withCount('photosOnTheirWay'),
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

    #[Endpoint(title: 'List the authenticated agent\'s listings')]
    public function myListings(MyListingsRequest $request): JsonResponse
    {
        $agent = $request->user();
        $statuses = $request->validated('status', []);

        $listings = $this->ranking->withPopularity($agent->marketActivities()->getQuery())
            ->with(self::OWN_RELATIONS)
            ->when($statuses !== [], fn (Builder $query): Builder => $query->whereIn('status', $statuses))
            ->latest()
            ->latest('id')
            ->paginate($request->integer('per_page', 15));

        return response()->json(
            OwnListingResource::collection($listings)
                ->additional(['meta' => [
                    'counts' => $this->listingService->countsByStatus($agent),
                    'active_limit' => $this->quota->publicLimitFor($agent),
                    'plan_end' => $this->kept->planEnd($agent),
                    'last_plan_end' => $this->kept->lastPlanEnd($agent),
                ]])
                ->response()
                ->getData(true),
        );
    }

    #[Endpoint(title: 'Choose the listings that stay online when the plan ends')]
    public function keep(KeepListingsRequest $request): JsonResponse
    {
        $uuids = array_map('strtolower', $request->validated('listings'));

        $this->kept->choose($request->user(), $uuids);

        return response()->json(['data' => ['kept' => $uuids]]);
    }

    #[Endpoint(title: 'Show one of the authenticated agent\'s listings, whatever its status')]
    public function myListing(MarketActivity $listing): JsonResponse
    {
        $this->authorize('view', $listing);

        return response()->json([
            'data' => new OwnListingResource($listing->load([...self::OWN_RELATIONS, 'property.amenities'])),
        ]);
    }

    #[Endpoint(title: 'Create a new listing (draft)')]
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

    #[Endpoint(title: 'Update a listing')]
    public function update(UpdateMarketActivityRequest $request, MarketActivity $listing): JsonResponse
    {
        $this->authorize('update', $listing);

        $listing = $this->listingService->update($listing, $request->resolved());

        return response()->json([
            'data' => new MarketActivityResource($listing),
        ]);
    }

    #[Endpoint(title: 'Publish a draft listing')]
    public function publish(Request $request, MarketActivity $listing): JsonResponse
    {
        $this->authorize('publish', $listing);

        $listing = $this->listingService->publish($listing);

        return response()->json([
            'data' => new MarketActivityResource($listing),
        ]);
    }

    #[Endpoint(title: 'Mark a live listing rented or sold')]
    public function conclude(Request $request, MarketActivity $listing): JsonResponse
    {
        $this->authorize('conclude', $listing);

        $listing = $this->listingService->conclude($listing);

        return response()->json([
            'data' => new MarketActivityResource($listing),
        ]);
    }

    #[Endpoint(title: 'Archive a listing')]
    public function archive(Request $request, MarketActivity $listing): JsonResponse
    {
        $this->authorize('archive', $listing);

        $listing = $this->listingService->archive($listing);

        return response()->json(array_filter([
            'data' => new MarketActivityResource($listing),

            'meta' => $this->republishWarning($listing),
        ]));
    }

    #[Endpoint(title: 'Delete a listing')]
    public function destroy(Request $request, MarketActivity $listing): JsonResponse
    {
        $this->authorize('delete', $listing);

        $this->listingService->delete($listing);

        return response()->json(null, 204);
    }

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
