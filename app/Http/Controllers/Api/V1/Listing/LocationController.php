<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Listing;

use App\Enums\LocationType;
use App\Enums\MarketActivityStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\LocationResource;
use App\Models\Location;
use App\Services\Listing\CatalogueCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class LocationController extends Controller
{
    /**
     * List locations, optionally filtered by type or parent.
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['sometimes', 'string', Rule::enum(LocationType::class)],
            'parent_id' => ['sometimes', 'uuid', 'exists:locations,uuid'],
        ]);

        $query = Location::query();

        if (isset($validated['type'])) {
            $query->where('type', $validated['type']);
        }

        if (isset($validated['parent_id'])) {
            $parentId = Location::where('uuid', $validated['parent_id'])->value('id');
            $query->where('parent_id', $parentId);
        } elseif (! isset($validated['type'])) {
            $query->whereNull('parent_id');
        }

        $locations = $query->with('children')->orderBy('name')->get();

        return response()->json([
            'data' => LocationResource::collection($locations),
        ]);
    }

    /**
     * Show a single location with its children.
     */
    public function show(Location $location): JsonResponse
    {
        return response()->json([
            'data' => new LocationResource($location->load('children')),
        ]);
    }

    /**
     * Full location hierarchy with active listing counts per node (public).
     * Cached with the listings, because every listing that goes on or off the
     * market moves a count.
     */
    public function tree(CatalogueCache $catalogue): JsonResponse
    {
        return response()->json($catalogue->remember(CatalogueCache::LISTINGS, 'tree', [], function (): array {
            $listingCounts = DB::table('market_activities')
                ->join('properties', 'market_activities.property_id', '=', 'properties.id')
                ->where('market_activities.status', MarketActivityStatus::ACTIVE->value)
                ->whereNull('market_activities.deleted_at')
                ->whereNull('properties.deleted_at')
                ->select('properties.location_id', DB::raw('COUNT(*) as count'))
                ->groupBy('properties.location_id')
                ->pluck('count', 'location_id');

            $locations = Location::query()
                ->orderBy('name')
                ->get();

            return ['data' => $this->buildTree($locations, null, $listingCounts)];
        }));
    }

    /**
     * Recursively build tree with listing counts bubbled up from leaves.
     *
     * @param  Collection<int, Location>  $locations
     * @param  Collection<int, int>  $listingCounts
     * @return array<int, array<string, mixed>>
     */
    private function buildTree($locations, ?int $parentId, $listingCounts): array
    {
        $nodes = [];

        foreach ($locations->where('parent_id', $parentId) as $location) {
            $children = $this->buildTree($locations, $location->id, $listingCounts);

            $childrenCount = array_sum(array_column($children, 'listing_count'));
            $ownCount = $listingCounts[$location->id] ?? 0;

            $node = [
                'id' => $location->uuid,
                'name' => $location->name,
                'aliases' => $location->aliases ?? [],
                'type' => $location->type->value,
                'lat' => $location->lat,
                'lng' => $location->long,
                'listing_count' => $ownCount + $childrenCount,
            ];

            if (! empty($children)) {
                $node['children'] = $children;
            }

            $nodes[] = $node;
        }

        return $nodes;
    }
}
