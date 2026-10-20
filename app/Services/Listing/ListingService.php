<?php

declare(strict_types=1);

namespace App\Services\Listing;

use App\Enums\MarketActivityStatus;
use App\Enums\MarketActivityType;
use App\Enums\MediaType;
use App\Exceptions\BusinessRuleException;
use App\Http\Resources\V1\MediaResource;
use App\Models\Amenity;
use App\Models\Location;
use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Property;
use App\Models\PropertyType;
use App\Models\SavedListing;
use App\Models\User;
use App\Services\Media\ListingMediaGate;
use App\Services\Media\MediaVisibilityService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ListingService
{
    public function __construct(
        private ListingQuotaService $quota,
        private MediaVisibilityService $mediaVisibility,
        private ListingMediaGate $mediaGate,
    ) {}

    /**
     * Create a new market activity (listing) in draft status.
     *
     * @param  array<string, mixed>  $data
     */
    public function store(User $user, array $data): MarketActivity
    {
        $data['status'] = MarketActivityStatus::DRAFT->value;

        if (isset($data['property_id'])) {
            $data['property_id'] = Property::where('uuid', $data['property_id'])->value('id');
        }

        $listing = $user->marketActivities()->create($data);

        return $listing->load(['property.propertyType', 'property.location', 'property.amenities']);
    }

    /**
     * Update a market activity.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(MarketActivity $listing, array $data): MarketActivity
    {
        $listing->update($data);

        return $listing->fresh(['property.propertyType', 'property.location', 'property.amenities', 'media']);
    }

    /**
     * Publish a draft listing (set to active).
     *
     * The plan's live-listing allowance is checked here rather than in the
     * controller, so it holds for every route into publishing — the same reasoning
     * that put the clearance check in the policy as well as the middleware (#25).
     *
     * Drafting stays unlimited: the quota is on what renters can see, not on what
     * an agent may prepare.
     */
    public function publish(MarketActivity $listing): MarketActivity
    {
        DB::transaction(function () use ($listing): void {
            /*
             * One publish per agent at a time (#236). Two drafts published
             * together would otherwise both pass a quota that only one of them
             * fits, and the nightly sweep then takes every listing down. With
             * the agent's row locked, the count and the status change are one
             * step, and the listing is re-read so a publish that waited sees
             * the one before it.
             */
            User::query()->whereKey($listing->user_id)->lockForUpdate()->first();

            // And the property, which photo changes lock too (#243), so a photo
            // deleted or swapped mid-publish waits instead of slipping past the
            // gates below. Users before properties, on every path.
            Property::query()->whereKey($listing->property_id)->lockForUpdate()->first();
            $listing->refresh();

            /*
             * The only refused source is "already live" (#53). Publishing from
             * ARCHIVED is not a defect to close: unpublish → edit → republish is the
             * only way to change a live listing (#102), and re-listing a home that
             * was let or sold is the normal end of the cycle.
             */
            if ($listing->status === MarketActivityStatus::ACTIVE) {
                throw new BusinessRuleException('This listing is already live.', 'LISTING_ALREADY_ACTIVE');
            }

            $this->quota->assertCanPublish($listing->user);
            $this->mediaGate->assertPublishable($listing->load(['media', 'property.media']));

            $listing->update(['status' => MarketActivityStatus::ACTIVE->value]);
        });

        // Photos come back with the listing (#113).
        $this->mediaVisibility->syncForListing($listing->fresh()->load(['media', 'property.media']));

        return $listing->fresh();
    }

    /**
     * The home found its taker: a rental becomes RENTED, a sale SOLD (#53).
     *
     * The outcome is read from the listing's own type rather than asked for, so
     * a rental cannot be marked "sold". It is not terminal — publish() takes a
     * concluded listing live again when the home comes back on the market — and
     * because the quota counts live listings only, concluding one hands the
     * agent their slot back. That is the incentive that keeps the board honest:
     * leaving a let home published costs them a slot.
     */
    public function conclude(MarketActivity $listing): MarketActivity
    {
        if ($listing->status !== MarketActivityStatus::ACTIVE) {
            throw new BusinessRuleException('Only a live listing can be marked rented or sold.', 'LISTING_NOT_CONCLUDABLE');
        }

        $concluded = $listing->type === MarketActivityType::RENT
            ? MarketActivityStatus::RENTED
            : MarketActivityStatus::SOLD;

        $listing->update(['status' => $concluded->value]);

        // Nothing links to the photos any more, so they come off the public
        // disk exactly as they would on archive (#113).
        $this->mediaVisibility->syncForListing($listing->fresh()->load(['media', 'property.media']));

        return $listing->fresh();
    }

    /**
     * Archive a listing.
     */
    public function archive(MarketActivity $listing): MarketActivity
    {
        if ($listing->status === MarketActivityStatus::ARCHIVED) {
            throw new BusinessRuleException('This listing is already archived.', 'LISTING_ALREADY_ARCHIVED');
        }

        $listing->update(['status' => MarketActivityStatus::ARCHIVED->value]);

        $this->mediaVisibility->syncForListing($listing->fresh()->load(['media', 'property.media']));

        return $listing->fresh();
    }

    /**
     * Soft-delete a listing.
     */
    public function delete(MarketActivity $listing): void
    {
        $listing->delete();
    }

    /**
     * Eager loads for listing tiles (feed and agent profile): at most three
     * non-concealed images plus a count, and no amenities, which no tile renders.
     *
     * The count sits on the property's own eager load because `withCount` on
     * the market activity would count the wrong relation.
     *
     * Images only, in both the load and the count. Uploads accept video, and the
     * first upload becomes the cover whatever its type, so without the filter a
     * listing whose first upload was a video would lead its tile with a video
     * that has no variants, and `media_count` — which drives "N photos" and the
     * tile's shape — would count it as a photo.
     *
     * @return array<int|string, mixed>
     */
    private function tileEagerLoads(): array
    {
        return [
            'property' => fn ($q) => $q->withCount([
                'media' => fn ($m) => $m->whereNull('concealed_at')->where('type', MediaType::IMAGE),
            ]),
            'property.propertyType',
            'property.location',
            'property.media' => fn ($q) => $q->whereNull('concealed_at')
                ->where('type', MediaType::IMAGE)
                ->orderByDesc('is_primary')->orderBy('order')->orderBy('id')
                ->limit(3),
            'user.trustScore',
            'currency',
            'country',
        ];
    }

    /**
     * One agent's live listings, for their public profile (#134).
     *
     * Geo-fenced exactly like browsing: `$countryId` non-null restricts to that
     * country, null (admin) shows every one. Scoping this loosely would make
     * the agent profile a way around the fence that `search()` applies.
     *
     * `id` breaks ties in `created_at` for the reason given on `search()`.
     */
    public function forAgent(User $agent, ?int $countryId = null, int $perPage = 15): LengthAwarePaginator
    {
        $query = MarketActivity::query()
            ->where('user_id', $agent->id)
            ->where('status', MarketActivityStatus::ACTIVE)
            ->with($this->tileEagerLoads());

        if ($countryId !== null) {
            $query->where('country_id', $countryId);
        }

        return $query->latest()->orderBy('id', 'desc')->paginate(min($perPage, 100));
    }

    /**
     * Search and filter active listings.
     *
     * `$countryId` is the geo-fence boundary: if non-null, only listings in
     * that country are returned. Pass null to see every active listing
     * (admin-only — controllers must enforce that).
     *
     * @param  array<string, mixed>  $filters
     */
    public function search(array $filters, ?int $countryId = null): LengthAwarePaginator
    {
        $filters = $this->resolveFilterUuids($filters);

        $query = MarketActivity::query()
            ->where('status', MarketActivityStatus::ACTIVE)
            ->with($this->tileEagerLoads());

        if ($countryId !== null) {
            $query->where('country_id', $countryId);
        }

        if (isset($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        if (isset($filters['min_price'])) {
            $query->where('price', '>=', $filters['min_price']);
        }

        if (isset($filters['max_price'])) {
            $query->where('price', '<=', $filters['max_price']);
        }

        /*
         * One correlated subquery, not six. Each whereHas emits its own
         * EXISTS (SELECT … FROM properties …); null values (a present but
         * empty query-string key) are dropped so they never produce an
         * empty EXISTS. `false` and `0` are real values and survive.
         */
        $propertyFilters = array_filter(
            array_intersect_key($filters, array_flip([
                'location_id', 'property_type_id', 'min_bedrooms', 'max_bedrooms', 'is_furnished', 'amenity_ids',
            ])),
            fn (mixed $value): bool => $value !== null && $value !== [],
        );

        if ($propertyFilters !== []) {
            $query->whereHas('property', function ($q) use ($propertyFilters): void {
                if (isset($propertyFilters['location_id'])) {
                    $q->where('location_id', $propertyFilters['location_id']);
                }

                if (isset($propertyFilters['property_type_id'])) {
                    $q->where('property_type_id', $propertyFilters['property_type_id']);
                }

                if (isset($propertyFilters['min_bedrooms'])) {
                    $q->where('bedrooms', '>=', $propertyFilters['min_bedrooms']);
                }

                if (isset($propertyFilters['max_bedrooms'])) {
                    $q->where('bedrooms', '<=', $propertyFilters['max_bedrooms']);
                }

                if (isset($propertyFilters['is_furnished'])) {
                    $q->where('is_furnished', $propertyFilters['is_furnished']);
                }

                if (! empty($propertyFilters['amenity_ids'])) {
                    $amenityIds = $propertyFilters['amenity_ids'];
                    $q->whereHas(
                        'amenities',
                        fn ($aq) => $aq->whereIn('amenities.id', $amenityIds),
                        '>=',
                        count($amenityIds),
                    );
                }
            });
        }

        /*
         * `id` is the tiebreaker, in the same direction as the sort so a
         * (sort column, id) index serves both. `available_from` is a DATE and
         * prices repeat, so without it rows that tie have no defined order and
         * OFFSET pagination can repeat or skip them between pages — a tile seen
         * twice, or never, in infinite scroll.
         */
        $allowedSorts = ['created_at', 'price', 'available_from'];
        $sortBy = in_array($filters['sort_by'] ?? null, $allowedSorts, true) ? $filters['sort_by'] : 'created_at';
        $sortDirection = ($filters['sort_direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
        $query->orderBy($sortBy, $sortDirection)->orderBy('id', $sortDirection);

        $perPage = min((int) ($filters['per_page'] ?? 15), 100);

        return $query->paginate($perPage);
    }

    /**
     * Fetch lightweight pin data for the map viewport.
     *
     * `$countryId` mirrors the geo-fence behavior of search(): non-null
     * restricts pins to that country, null (admin) shows everything.
     *
     * @param  array<string, mixed>  $filters
     * @return array{data: array<int, array<string, mixed>>, meta: array{total: int, bounds_limited: bool}}
     */
    public function mapPins(array $filters, ?int $countryId = null): array
    {
        $filters = $this->resolveFilterUuids($filters);

        $pinCap = 500;

        $query = MarketActivity::query()
            ->where('market_activities.status', MarketActivityStatus::ACTIVE)
            ->join('properties', 'market_activities.property_id', '=', 'properties.id')
            ->join('locations', 'properties.location_id', '=', 'locations.id')
            ->join('property_types', 'properties.property_type_id', '=', 'property_types.id')
            ->join('currencies', 'market_activities.currency_id', '=', 'currencies.id')
            ->select([
                'market_activities.uuid as listing_uuid',
                'locations.lat',
                'locations.long as lng',
                'market_activities.price',
                'currencies.iso_code as currency',
                'market_activities.type',
                'properties.title',
                'properties.bedrooms',
                'properties.is_furnished',
                'property_types.name as property_type',
            ])
            ->selectSub($this->coverMediaIdSubquery(), 'cover_media_id');

        if ($countryId !== null) {
            $query->where('market_activities.country_id', $countryId);
        }

        if (isset($filters['bounds'])) {
            $bounds = explode(',', $filters['bounds']);
            if (count($bounds) === 4) {
                [$swLat, $swLng, $neLat, $neLng] = $bounds;
                $query->whereBetween('locations.lat', [(float) $swLat, (float) $neLat])
                    ->whereBetween('locations.long', [(float) $swLng, (float) $neLng]);
            }
        }

        if (isset($filters['type'])) {
            $query->where('market_activities.type', $filters['type']);
        }

        if (isset($filters['min_price'])) {
            $query->where('market_activities.price', '>=', $filters['min_price']);
        }

        if (isset($filters['max_price'])) {
            $query->where('market_activities.price', '<=', $filters['max_price']);
        }

        if (isset($filters['property_type_id'])) {
            $query->where('properties.property_type_id', $filters['property_type_id']);
        }

        if (isset($filters['min_bedrooms'])) {
            $query->where('properties.bedrooms', '>=', $filters['min_bedrooms']);
        }

        if (isset($filters['is_furnished'])) {
            $query->where('properties.is_furnished', $filters['is_furnished']);
        }

        if (! empty($filters['amenity_ids'])) {
            $amenityIds = $filters['amenity_ids'];
            $query->whereExists(function ($sub) use ($amenityIds) {
                $sub->selectRaw('1')
                    ->from('amenity_property')
                    ->whereColumn('amenity_property.property_id', 'properties.id')
                    ->whereIn('amenity_property.amenity_id', $amenityIds)
                    ->groupBy('amenity_property.property_id')
                    ->havingRaw('COUNT(DISTINCT amenity_property.amenity_id) = ?', [count($amenityIds)]);
            });
        }

        $total = $query->count();
        $boundsLimited = $total > $pinCap;

        /*
         * Newest first with `id` as the tiebreaker, matching the feed's default
         * sort. Without it the cap keeps whichever 500 rows the plan happens to
         * reach first. Page query only: ordering a COUNT is wasted work.
         */
        $pins = $query
            ->orderByDesc('market_activities.created_at')
            ->orderByDesc('market_activities.id')
            ->limit($pinCap)
            ->get();

        /*
         * One query for every cover, however many pins there are. The cover id
         * was chosen per row in SQL; the rows themselves are loaded together so
         * MediaResource can build the variant URLs the feed tiles carry.
         */
        $covers = Media::query()
            ->whereIn('id', $pins->pluck('cover_media_id')->filter()->all())
            ->get()
            ->keyBy('id');

        $data = $pins->map(function ($pin) use ($covers): array {
            $cover = $covers->get($pin->cover_media_id);
            $attributes = $pin->toArray();
            unset($attributes['cover_media_id'], $attributes['listing_uuid']);

            return [
                'id' => $pin->listing_uuid,
                ...$attributes,
                'price_label' => $this->abbreviatePrice((float) $pin->price),
                'image' => $cover === null ? null : (new MediaResource($cover))->resolve(),
            ];
        })->all();

        return [
            'data' => $data,
            'meta' => [
                'total' => $total,
                'bounds_limited' => $boundsLimited,
            ],
        ];
    }

    /**
     * Correlated subquery yielding the id of a listing's cover image.
     *
     * Chooses exactly as {@see self::tileEagerLoads()} does — images only, not
     * concealed, primary first, then `order`, then `id` — so a pin and a tile
     * never show different photos of the same listing. At most one row per
     * property, so it cannot multiply pins the way a join would.
     */
    private function coverMediaIdSubquery(): Builder
    {
        return Media::query()
            ->select('media.id')
            ->whereColumn('media.mediable_id', 'properties.id')
            ->where('media.mediable_type', (new Property)->getMorphClass())
            ->where('media.type', MediaType::IMAGE)
            ->whereNull('media.concealed_at')
            ->orderByDesc('media.is_primary')
            ->orderBy('media.order')
            ->orderBy('media.id')
            ->limit(1);
    }

    /**
     * Abbreviate a price for map pin display (e.g. 75000 → "75K", 1200000 → "1.2M").
     */
    private function abbreviatePrice(float $price): string
    {
        if ($price >= 1_000_000) {
            $value = $price / 1_000_000;

            return ($value == (int) $value ? (int) $value : number_format($value, 1)).'M';
        }

        if ($price >= 1_000) {
            $value = $price / 1_000;

            return ($value == (int) $value ? (int) $value : number_format($value, 1)).'K';
        }

        return (string) (int) $price;
    }

    /**
     * Save a listing for a user.
     */
    public function saveListing(User $user, MarketActivity $listing): SavedListing
    {
        return $user->savedListings()->firstOrCreate([
            'market_activity_id' => $listing->id,
        ]);
    }

    /**
     * Unsave a listing for a user.
     */
    public function unsaveListing(User $user, MarketActivity $listing): void
    {
        $user->savedListings()
            ->where('market_activity_id', $listing->id)
            ->delete();
    }

    /**
     * Resolve UUID-based filter values to internal IDs for database queries.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function resolveFilterUuids(array $filters): array
    {
        if (isset($filters['location_id'])) {
            $filters['location_id'] = Location::where('uuid', $filters['location_id'])->value('id');
        }

        if (isset($filters['property_type_id'])) {
            $filters['property_type_id'] = PropertyType::where('uuid', $filters['property_type_id'])->value('id');
        }

        if (! empty($filters['amenity_ids'])) {
            $filters['amenity_ids'] = Amenity::whereIn('uuid', $filters['amenity_ids'])->pluck('id')->all();
        }

        return $filters;
    }
}
