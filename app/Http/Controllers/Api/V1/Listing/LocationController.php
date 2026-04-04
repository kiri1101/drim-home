<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Listing;

use App\Enums\MarketActivityStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\LocationResource;
use App\Models\Location;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class LocationController extends Controller
{
    /**
     * List locations, optionally filtered by type or parent.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Location::query();

        if ($request->has('type')) {
            $query->where('type', $request->input('type'));
        }

        if ($request->has('parent_id')) {
            $query->where('parent_id', $request->input('parent_id'));
        } elseif (! $request->has('type')) {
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
     * Full location hierarchy with active listing counts per node.
     */
    public function tree(): JsonResponse
    {
        $listingCounts = DB::table('market_activities')
            ->join('properties', 'market_activities.property_id', '=', 'properties.id')
            ->where('market_activities.status', MarketActivityStatus::ACTIVE->value)
            ->whereNull('market_activities.deleted_at')
            ->whereNull('properties.deleted_at')
            ->select('properties.location_id', DB::raw('COUNT(*) as count'))
            ->groupBy('properties.location_id')
            ->pluck('count', 'location_id');

        $locations = Location::whereNull('deleted_at')
            ->orderBy('name')
            ->get();

        $tree = $this->buildTree($locations, null, $listingCounts);

        return response()->json(['data' => $tree]);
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
