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
use App\Policies\MarketActivityPolicy;
use App\Services\Media\ListingMediaGate;
use App\Services\Media\MediaVisibilityService;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

class ListingService
{
    public function __construct(
        private ListingQuotaService $quota,
        private MediaVisibilityService $mediaVisibility,
        private ListingMediaGate $mediaGate,
    ) {}

    public function store(User $user, array $data): MarketActivity
    {
        $data['status'] = MarketActivityStatus::DRAFT->value;

        $listing = DB::transaction(function () use ($user, $data): MarketActivity {
            User::query()->whereKey($user->id)->sharedLock()->first();

            if (isset($data['property_id'])) {
                $data['property_id'] = Property::where('uuid', $data['property_id'])->lockForUpdate()->firstOrFail(['id'])->id;
            }

            return $user->marketActivities()->create($data);
        });

        return $listing->load(['property.propertyType', 'property.location', 'property.amenities']);
    }

    public function update(MarketActivity $listing, array $data): MarketActivity
    {
        DB::transaction(function () use ($listing, $data): void {
            $this->lockUnlessLive($listing);
            $listing->update($data);
        });

        return $listing->fresh(['property.propertyType', 'property.location', 'property.amenities', 'media']);
    }

    public function countsByStatus(User $agent): array
    {
        $found = $agent->marketActivities()->toBase()
            ->groupBy('status')
            ->selectRaw('status, COUNT(*) AS total')
            ->pluck('total', 'status');

        return collect(MarketActivityStatus::cases())
            ->mapWithKeys(fn (MarketActivityStatus $status): array => [$status->value => (int) ($found[$status->value] ?? 0)])
            ->all();
    }

    public function publish(MarketActivity $listing): MarketActivity
    {
        DB::transaction(function () use ($listing): void {
            User::query()->whereKey($listing->user_id)->lockForUpdate()->first();

            Property::query()->whereKey($listing->property_id)->lockForUpdate()->firstOrFail();
            $this->reread($listing);
            $this->assertMayStillPublish($listing->user_id);

            if ($listing->status === MarketActivityStatus::ACTIVE) {
                throw new BusinessRuleException('This listing is already live.', 'LISTING_ALREADY_ACTIVE');
            }

            $this->quota->assertCanPublish($listing->user);
            $this->mediaGate->assertPublishable($listing->load(['media', 'property.media']));

            $listing->forceFill([
                'status' => MarketActivityStatus::ACTIVE->value,
                'published_at' => now(),
                'kept_at' => null,
            ])->save();
            $this->mediaVisibility->syncForListing($listing);
        });

        return $listing->fresh();
    }

    public function conclude(MarketActivity $listing): MarketActivity
    {
        if ($listing->status !== MarketActivityStatus::ACTIVE) {
            throw new BusinessRuleException('Only a live listing can be marked rented or sold.', 'LISTING_NOT_CONCLUDABLE');
        }

        $concluded = $listing->type === MarketActivityType::RENT
            ? MarketActivityStatus::RENTED
            : MarketActivityStatus::SOLD;

        $this->changeStatus($listing, $concluded);

        return $listing->fresh();
    }

    public function archive(MarketActivity $listing): MarketActivity
    {
        if ($listing->status === MarketActivityStatus::ARCHIVED) {
            throw new BusinessRuleException('This listing is already archived.', 'LISTING_ALREADY_ARCHIVED');
        }

        $this->changeStatus($listing, MarketActivityStatus::ARCHIVED);

        return $listing->fresh();
    }

    private function changeStatus(MarketActivity $listing, MarketActivityStatus $status): void
    {
        DB::transaction(function () use ($listing, $status): void {
            Property::query()->whereKey($listing->property_id)->lockForUpdate()->first();
            $listing->update(['status' => $status->value]);
            $this->mediaVisibility->syncForListing($listing);
        });
    }

    public function delete(MarketActivity $listing): void
    {
        DB::transaction(function () use ($listing): void {
            $this->lockUnlessLive($listing);
            $listing->delete();
        });
    }

    private function lockUnlessLive(MarketActivity $listing): void
    {
        Property::query()->whereKey($listing->property_id)->lockForUpdate()->first();
        $this->reread($listing);

        if ($listing->status === MarketActivityStatus::ACTIVE) {
            MarketActivityPolicy::deniedBecausePublished('listing')->authorize();
        }
    }

    private function reread(MarketActivity $listing): void
    {
        $listing->refresh();

        if ($listing->trashed()) {
            throw (new ModelNotFoundException)->setModel(MarketActivity::class);
        }
    }

    private function assertMayStillPublish(int $agentId): void
    {
        $agent = User::query()->findOrFail($agentId);

        if ($agent->isSuspended()) {
            Response::deny('Your account has been suspended.', 'ACCOUNT_SUSPENDED')->authorize();
        }

        if ($agent->profile?->publishing_enabled_at === null) {
            Response::deny('Your agent account is awaiting approval. You can prepare listings, but not publish them yet.', 'AGENT_NOT_APPROVED')->authorize();
        }
    }

    private function tileEagerLoads(): array
    {
        return [
            'property' => fn ($q) => $q->withCount([
                'media' => fn ($m) => $m->whereNull('concealed_at')->where('type', MediaType::IMAGE),
                'photosOnTheirWay',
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

        $allowedSorts = ['created_at', 'price', 'available_from'];
        $sortBy = in_array($filters['sort_by'] ?? null, $allowedSorts, true) ? $filters['sort_by'] : 'created_at';
        $sortDirection = ($filters['sort_direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
        $query->orderBy($sortBy, $sortDirection)->orderBy('id', $sortDirection);

        $perPage = min((int) ($filters['per_page'] ?? 15), 100);

        return $query->paginate($perPage);
    }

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

        $pins = $query
            ->orderByDesc('market_activities.created_at')
            ->orderByDesc('market_activities.id')
            ->limit($pinCap)
            ->get();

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

    public function saveListing(User $user, MarketActivity $listing): SavedListing
    {
        return DB::transaction(function () use ($user, $listing): SavedListing {
            $user->savedListings()->withTrashed()->where('market_activity_id', $listing->id)->lockForUpdate()->first();

            $saved = $user->savedListings()->withTrashed()->firstOrCreate([
                'market_activity_id' => $listing->id,
            ]);

            if ($saved->trashed()) {
                $saved->setCreatedAt(now())->restore();
            }

            return $saved;
        });
    }

    public function unsaveListing(User $user, MarketActivity $listing): void
    {
        $user->savedListings()
            ->where('market_activity_id', $listing->id)
            ->delete();
    }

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
