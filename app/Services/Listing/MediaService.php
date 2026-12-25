<?php

declare(strict_types=1);

namespace App\Services\Listing;

use App\Enums\MediaType;
use App\Jobs\DeletePhotoFiles;
use App\Jobs\ProcessMediaUpload;
use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Profile;
use App\Models\Property;
use App\Policies\MediaPolicy;
use App\Services\Media\MediaFiles;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class MediaService
{
    public function __construct(private MediaFiles $files) {}

    public function uploadForProperty(Property $property, array $files, array $options = []): array
    {
        return $this->storeThenRecord("properties/{$property->uuid}", $files, function (array $paths) use ($property, $files, $options): array {
            $this->lockUnpublishedProperty($property->id, 'property');

            $existingCount = $property->media()->count();
            $media = [];

            foreach (array_values($files) as $index => $file) {
                $type = $this->resolveMediaType($file);
                $record = $property->media()->make([
                    'type' => $type->value,
                    'url' => $paths[$index],
                    'mime_type' => $file->getMimeType(),
                    'size' => $file->getSize(),
                    'alt_text' => $options['alt_text'] ?? null,
                    'is_primary' => $existingCount === 0 && $index === 0,
                    'order' => $existingCount + $index,
                ]);
                $record->forceFill(['concealed_at' => $type === MediaType::IMAGE ? now() : null])->save();

                if ($type === MediaType::IMAGE) {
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

        $media = $this->storeThenRecord("avatars/{$profile->uuid}", [$file], function (array $paths) use ($profile, $file): Media {
            $media = $profile->media()->create([
                'type' => MediaType::IMAGE->value,
                'url' => $paths[0],
                'mime_type' => $file->getMimeType(),
                'size' => $file->getSize(),
                'is_primary' => false,
                'order' => 0,
            ]);

            $profile->forceFill(['avatar_media_id' => $media->id])->save();

            ProcessMediaUpload::dispatch($media);

            return $media;
        });

        if ($previous !== null) {
            $this->delete($previous);
        }

        return $media;
    }

    private function storeThenRecord(string $directory, array $files, Closure $record): mixed
    {
        $disk = config('media.disks.uploads');
        $paths = [];
        $committed = false;

        try {
            foreach ($files as $file) {
                $paths[] = "{$directory}/{$file->hashName()}";
                $file->store($directory, $disk);
            }

            return DB::transaction(function () use ($record, $paths, &$committed): mixed {
                DB::afterCommit(function () use (&$committed): void {
                    $committed = true;
                });

                return $record($paths);
            });
        } catch (Throwable $failure) {
            if (! $committed) {
                rescue(fn (): bool => Storage::disk($disk)->delete($paths));
            }

            throw $failure;
        }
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

            DeletePhotoFiles::dispatch($media->uuid, $this->files->pathsByDisk($media));
        });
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
