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
        /*
         * One upload per property at a time (#237). The count decides the cover
         * photo and the order: two first uploads in flight together both read
         * zero and both marked a cover, and the single-primary index turned the
         * second into a 500 with its file left on the disk. A client uploading
         * photos as parallel requests hits that on every new property.
         */
        return DB::transaction(function () use ($property, $files, $options): array {
            $this->lockUnpublishedProperty($property->id, 'property');

            $existingCount = $property->media()->count();
            $media = [];

            foreach ($files as $index => $file) {
                $path = $file->store("properties/{$property->uuid}", 'public');

                $record = $property->media()->create([
                    'type' => $this->resolveMediaType($file)->value,
                    'url' => $path,
                    'mime_type' => $file->getMimeType(),
                    'size' => $file->getSize(),
                    'alt_text' => $options['alt_text'] ?? null,
                    'is_primary' => $existingCount === 0 && $index === 0,
                    'order' => $existingCount + $index,
                ]);

                /*
                 * Queued rather than inline: encoding three widths in two formats
                 * takes seconds per photo, and an agent uploading ten at once would
                 * otherwise wait a minute on a spinner. The row exists immediately;
                 * the derivatives arrive behind it.
                 *
                 * Until the job runs, the raw upload is still on the public disk —
                 * which is why the EXIF window closes at processing time, not at
                 * upload time. On a working queue that window is seconds.
                 */
                if ($record->type === MediaType::IMAGE) {
                    ProcessMediaUpload::dispatch($record);
                }

                $media[] = $record;
            }

            return $media;
        });
    }

    /**
     * Replace a profile's avatar with an uploaded image (#135).
     *
     * The same shape as a listing photo — stored, row created, processing
     * queued — so the avatar gets the same EXIF strip and derivatives. The
     * previous avatar is deleted rather than kept: a profile has one, and
     * orphaned files nobody can reach are just storage nobody audits.
     */
    public function replaceAvatar(Profile $profile, UploadedFile $file): Media
    {
        $previous = $profile->avatarMedia;

        $media = $profile->media()->create([
            'type' => MediaType::IMAGE->value,
            'url' => $file->store("avatars/{$profile->uuid}", 'public'),
            'mime_type' => $file->getMimeType(),
            'size' => $file->getSize(),
            /*
             * Not primary. "Primary" picks the cover out of many photos, which a
             * profile does not have — the avatar is identified by
             * profiles.avatar_media_id. Marking it primary also collides with the
             * partial unique index on (mediable_type, mediable_id) WHERE
             * is_primary while the avatar being replaced is still there.
             */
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

    /**
     * Remove a profile's avatar, if it has one. The nullOnDelete foreign key
     * clears the column; the row and its file go.
     */
    public function removeAvatar(Profile $profile): void
    {
        $media = $profile->avatarMedia;

        if ($media === null) {
            return;
        }

        $this->delete($media);
        $profile->refresh();
    }

    /**
     * Delete a media file and its storage.
     *
     * The file goes after the row: a delete refused under the lock must not
     * leave a photo pointing at a file that is gone.
     */
    public function delete(Media $media): void
    {
        DB::transaction(function () use ($media): void {
            $this->lockUnpublishedProperty($this->owningPropertyId($media), 'photo');

            $media->delete();
        });

        Storage::disk('public')->delete($media->url);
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
            $this->lockUnpublishedProperty($this->owningPropertyId($media), 'photo');

            Media::where('mediable_type', $media->mediable_type)
                ->where('mediable_id', $media->mediable_id)
                ->update(['is_primary' => false]);

            $media->update(['is_primary' => true]);
        });
    }

    /**
     * Locks the property a photo change touches, then checks the #102 freeze
     * again under the lock (#243).
     *
     * The policy checks the freeze before the write. A publish committing in
     * between used to let the change land on a live listing, past the publish
     * gates. publish() takes the same lock, so the two take turns: a change that
     * waited behind a publish finds the listing live, and is refused as the
     * policy would have refused it. An avatar belongs to no property and takes
     * no lock.
     */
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

    /**
     * The property a photo belongs to: its own, or its listing's. Null for an
     * avatar.
     */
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
