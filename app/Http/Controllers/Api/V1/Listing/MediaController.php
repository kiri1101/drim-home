<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Listing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Listing\StoreMediaRequest;
use App\Http\Resources\V1\MediaResource;
use App\Models\Media;
use App\Models\Property;
use App\Services\Listing\MediaService;
use Dedoc\Scramble\Attributes\Endpoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MediaController extends Controller
{
    public function __construct(
        private MediaService $mediaService,
    ) {}

    #[Endpoint(title: 'Upload media files for a property')]
    public function store(StoreMediaRequest $request, Property $property): JsonResponse
    {
        $this->authorize('update', $property);

        $media = $this->mediaService->uploadForProperty(
            $property,
            $request->file('files'),
            $request->only('alt_text'),
        );

        return response()->json([
            'data' => MediaResource::collection($media),
        ], 201);
    }

    #[Endpoint(title: 'Set a media item as primary')]
    public function setPrimary(Request $request, Media $medium): JsonResponse
    {
        $this->authorize('update', $medium);

        $this->mediaService->setPrimary($medium);

        return response()->json([
            'data' => new MediaResource($medium->fresh()),
        ]);
    }

    #[Endpoint(title: 'Delete a media item')]
    public function destroy(Request $request, Media $medium): JsonResponse
    {
        $this->authorize('delete', $medium);

        $this->mediaService->delete($medium);

        return response()->json(null, 204);
    }
}
