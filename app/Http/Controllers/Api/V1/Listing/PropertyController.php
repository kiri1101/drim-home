<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Listing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Listing\StorePropertyRequest;
use App\Http\Requests\Listing\UpdatePropertyRequest;
use App\Http\Resources\V1\PropertyResource;
use App\Models\Property;
use App\Services\Listing\PropertyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PropertyController extends Controller
{
    public function __construct(
        private PropertyService $propertyService,
    ) {}

    /**
     * List the authenticated agent's properties.
     */
    public function index(Request $request): JsonResponse
    {
        $properties = $request->user()
            ->properties()
            ->with(['owner', 'propertyType', 'location', 'amenities', 'media'])
            ->latest()
            ->paginate(min($request->integer('per_page', 15), 100));

        return response()->json(
            PropertyResource::collection($properties)->response()->getData(true),
        );
    }

    /**
     * Create a new property.
     */
    public function store(StorePropertyRequest $request): JsonResponse
    {
        $property = $this->propertyService->store(
            $request->user(),
            $request->validated(),
        );

        return response()->json([
            'data' => new PropertyResource($property),
        ], 201);
    }

    /**
     * Show a specific property.
     */
    public function show(Request $request, Property $property): JsonResponse
    {
        if ($property->owner_id !== $request->user()->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return response()->json([
            'data' => new PropertyResource($property->load(['propertyType', 'location', 'amenities', 'media'])),
        ]);
    }

    /**
     * Update a property.
     */
    public function update(UpdatePropertyRequest $request, Property $property): JsonResponse
    {
        if ($property->owner_id !== $request->user()->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $property = $this->propertyService->update($property, $request->validated());

        return response()->json([
            'data' => new PropertyResource($property),
        ]);
    }

    /**
     * Delete a property.
     */
    public function destroy(Request $request, Property $property): JsonResponse
    {
        if ($property->owner_id !== $request->user()->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $this->propertyService->delete($property);

        return response()->json(null, 204);
    }
}
