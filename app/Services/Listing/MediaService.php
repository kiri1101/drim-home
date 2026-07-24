<?php

declare(strict_types=1);

namespace App\Services\Listing;

use App\Enums\MediaType;
use App\Models\Media;
use App\Models\Property;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MediaService
{
    /**
     * Upload files and attach them to a property.
     *
     * @param  array<int, UploadedFile>  $files
     * @param  array<string, mixed>  $options
     * @return array<int, Media>
     */
    public function uploadForProperty(Property $property, array $files, array $options = []): array
    {
        $existingCount = $property->media()->count();
        $media = [];

        foreach ($files as $index => $file) {
            $path = $file->store("properties/{$property->uuid}", 'public');

            $media[] = $property->media()->create([
                'type' => $this->resolveMediaType($file)->value,
                'url' => $path,
                'mime_type' => $file->getMimeType(),
                'size' => $file->getSize(),
                'alt_text' => $options['alt_text'] ?? null,
                'is_primary' => $existingCount === 0 && $index === 0,
                'order' => $existingCount + $index,
            ]);
        }

        return $media;
    }

    /**
     * Delete a media file and its storage.
     */
    public function delete(Media $media): void
    {
        Storage::disk('public')->delete($media->url);
        $media->delete();
    }

    /**
     * Set a media item as primary for its parent. The clear-then-set is wrapped
     * in a transaction so concurrent calls can't interleave into two primaries
     * (or none); the partial unique index on (mediable_type, mediable_id) WHERE
     * is_primary enforces the one-primary-per-parent invariant at the DB level.
     */
    public function setPrimary(Media $media): void
    {
        DB::transaction(function () use ($media): void {
            Media::where('mediable_type', $media->mediable_type)
                ->where('mediable_id', $media->mediable_id)
                ->update(['is_primary' => false]);

            $media->update(['is_primary' => true]);
        });
    }

    private function resolveMediaType(UploadedFile $file): MediaType
    {
        $mimeType = $file->getMimeType() ?? '';

        if (str_starts_with($mimeType, 'video/')) {
            return MediaType::VIDEO;
        }

        return MediaType::IMAGE;
    }
}
