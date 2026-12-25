<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Listing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Listing\StoreMediaRequest;
use App\Http\Resources\V1\MediaResource;
use App\Http\Resources\V1\OwnPhotoResource;
use App\Models\Media;
use App\Models\Property;
use App\Services\Listing\MediaService;
use App\Services\Media\ListingMediaGate;
use App\Services\Media\MediaFiles;
use Dedoc\Scramble\Attributes\Endpoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MediaController extends Controller
{
    public function __construct(
        private MediaService $mediaService,
        private MediaFiles $files,
        private ListingMediaGate $gate,
    ) {}

    #[Endpoint(title: 'List the photos of a property, with what each one still needs')]
    public function index(Property $property): JsonResponse
    {
        $this->authorize('view', $property);

        $photos = $this->gate->photosAmong($property->media);
        $problems = $this->gate->problems($photos);

        return response()->json([
            'data' => $photos->map(fn (Media $photo): OwnPhotoResource => new OwnPhotoResource($photo, $problems[$photo->uuid] ?? null)),
            'meta' => $this->gate->summary($photos),
        ]);
    }

    #[Endpoint(title: 'Show one of the authenticated agent\'s photos, even when it is hidden from the public')]
    public function preview(Media $medium): StreamedResponse
    {
        $this->authorize('view', $medium);

        [$disk, $path] = $this->files->preview($medium) ?? abort(404);

        return $disk->response($path, headers: [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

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
