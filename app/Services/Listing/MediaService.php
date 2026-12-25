<?php

declare(strict_types=1);

namespace App\Services\Listing;

use App\Enums\MediaType;
use App\Jobs\ProcessMediaUpload;
use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Profile;
use App\Models\Property;
use App\Policies\MediaPolicy;
use App\Services\Media\MediaFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class MediaService
{
    public function __construct(private MediaFiles $files) {}

    public function uploadForProperty(Property $property, array $files, array $options = []): array
    {
        $stored = [];

        try {
            return $this->storeForProperty($property, $files, $options, $stored);
        } catch (Throwable $failure) {
            rescue(fn (): bool => Storage::disk(config('media.disks.uploads'))->delete($stored));

            throw $failure;
        }
    }

    private function storeForProperty(Property $property, array $files, array $options, array &$stored): array
    {
        return DB::transaction(function () use ($property, $files, $options, &$stored): array {
            $this->lockUnpublishedProperty($property->id, 'property');

            $existingCount = $property->media()->count();
            $media = [];

            foreach ($files as $index => $file) {
                $path = $file->store("properties/{$property->uuid}", config('media.disks.uploads'));
                $stored[] = $path;

                $record = $property->media()->create([
                    'type' => $this->resolveMediaType($file)->value,
                    'url' => $path,
                    'mime_type' => $file->getMimeType(),
                    'size' => $file->getSize(),
                    'alt_text' => $options['alt_text'] ?? null,
                    'is_primary' => $existingCount === 0 && $index === 0,
                    'order' => $existingCount + $index,
                ]);

                if ($record->type === MediaType::IMAGE) {
                    ProcessMediaUpload::dispatch($record);
                }

                $media[] = $record;
            }

            return $media;
        });
    }

    public function replaceAvatar(Profile $profile, UploadedFile $file): Media
    {
        $previous = $profile->avatarMedia;

        $media = $profile->media()->create([
            'type' => MediaType::IMAGE->value,
            'url' => $file->store("avatars/{$profile->uuid}", config('media.disks.uploads')),
            'mime_type' => $file->getMimeType(),
            'size' => $file->getSize(),
            'is_primary' => false,
            'order' => 0,
        ]);

        $profile->forceFill(['avatar_media_id' => $media->id])->save();

        if ($previous !== null) {
            $this->delete($previous);
        }

        ProcessMediaUpload::dispatch($media);

        return $media;
    }

    public function removeAvatar(Profile $profile): void
    {
        $media = $profile->avatarMedia;

        if ($media === null) {
            return;
        }

        $this->delete($media);
        $profile->refresh();
    }

    public function delete(Media $media): void
    {
        DB::transaction(function () use ($media): void {
            $this->lockUnpublishedProperty($this->owningPropertyId($media), 'photo');

            $media->delete();
        });

        $this->files->delete($media);
    }

    public function setPrimary(Media $media): void
    {
        DB::transaction(function () use ($media): void {
            $this->lockUnpublishedProperty($this->owningPropertyId($media), 'photo');

            Media::where('mediable_type', $media->mediable_type)
                ->where('mediable_id', $media->mediable_id)
                ->update(['is_primary' => false]);

            $media->update(['is_primary' => true]);
        });
    }

    private function lockUnpublishedProperty(?int $propertyId, string $what): void
    {
        if ($propertyId === null) {
            return;
        }

        $property = Property::query()->whereKey($propertyId)->lockForUpdate()->firstOrFail();

        if ($property->isLive()) {
            MediaPolicy::deniedBecausePublished($what)->authorize();
        }
    }

    private function owningPropertyId(Media $media): ?int
    {
        return match ($media->mediable_type) {
            Property::class => $media->mediable_id,
            MarketActivity::class => MarketActivity::query()->whereKey($media->mediable_id)->value('property_id'),
            default => null,
        };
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
