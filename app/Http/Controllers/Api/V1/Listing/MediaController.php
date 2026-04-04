<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Listing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Listing\StoreMediaRequest;
use App\Http\Resources\V1\MediaResource;
use App\Models\Media;
use App\Models\Property;
use App\Services\Listing\MediaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MediaController extends Controller
{
    public function __construct(
        private MediaService $mediaService,
    ) {}

    /**
     * Upload media files for a property.
     */
    public function store(StoreMediaRequest $request, Property $property): JsonResponse
    {
        if ($property->owner_id !== $request->user()->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $media = $this->mediaService->uploadForProperty(
            $property,
            $request->file('files'),
            $request->only('alt_text'),
        );

        return response()->json([
            'data' => MediaResource::collection($media),
        ], 201);
    }

    /**
     * Set a media item as primary.
     */
    public function setPrimary(Request $request, Media $medium): JsonResponse
    {
        $property = Property::find($medium->mediable_id);

        if (! $property || $property->owner_id !== $request->user()->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $this->mediaService->setPrimary($medium);

        return response()->json([
            'data' => new MediaResource($medium->fresh()),
        ]);
    }

    /**
     * Delete a media item.
     */
    public function destroy(Request $request, Media $medium): JsonResponse
    {
        $property = Property::find($medium->mediable_id);

        if (! $property || $property->owner_id !== $request->user()->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $this->mediaService->delete($medium);

        return response()->json(null, 204);
    }
}
