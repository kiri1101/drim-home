<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Listing;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\LocationResource;
use App\Models\Location;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
}
