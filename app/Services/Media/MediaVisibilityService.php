<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Enums\MarketActivityStatus;
use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Property;
use Illuminate\Support\Facades\Storage;

class MediaVisibilityService
{
    private const CONCEALED_PREFIX = 'concealed/';

    public function syncForListing(MarketActivity $listing): void
    {
        $listingIsVisible = $listing->status === MarketActivityStatus::ACTIVE;

        foreach ($listing->media as $media) {
            $this->apply($media, $listingIsVisible);
        }

        if ($listing->property !== null) {
            $this->syncForProperty($listing->property);
        }
    }

    public function syncForProperty(Property $property): void
    {
        $visible = $property->marketActivities()
            ->where('status', MarketActivityStatus::ACTIVE->value)
            ->exists();

        foreach ($property->media as $media) {
            $this->apply($media, $visible);
        }
    }

    public function syncForAgent(int $agentId): void
    {
        Property::query()
            ->where('owner_id', $agentId)
            ->with('media')
            ->chunkById(100, function ($properties): void {
                foreach ($properties as $property) {
                    $this->syncForProperty($property);
                }
            });
    }

    private function apply(Media $media, bool $shouldBeVisible): void
    {
        if (! $media->isProcessed()) {
            return;
        }

        $isConcealed = $media->concealed_at !== null;

        if ($shouldBeVisible === ! $isConcealed) {
            return;
        }

        $shouldBeVisible ? $this->reveal($media) : $this->conceal($media);
    }

    private function conceal(Media $media): void
    {
        if (! $media->isPooled()) {
            $public = Storage::disk(config('media.disks.derivatives'));
            $private = Storage::disk(config('media.disks.originals'));

            foreach ($this->variantPaths($media) as $path) {
                if (! $public->exists($path)) {
                    continue;
                }

                $private->put(self::CONCEALED_PREFIX.$path, $public->get($path));
                $public->delete($path);
            }
        }

        $media->forceFill(['concealed_at' => now()])->save();
    }

    private function reveal(Media $media): void
    {
        $public = Storage::disk(config('media.disks.derivatives'));
        $private = Storage::disk(config('media.disks.originals'));

        foreach ($this->variantPaths($media) as $path) {
            $parked = self::CONCEALED_PREFIX.$path;

            if (! $private->exists($parked)) {
                continue;
            }

            $public->put($path, $private->get($parked));
            $private->delete($parked);
        }

        $media->forceFill(['concealed_at' => null])->save();
    }

    private function variantPaths(Media $media): array
    {
        $paths = [];

        foreach ((array) config('media.widths') as $width) {
            foreach ((array) config('media.formats') as $format) {
                $paths[] = MediaPipeline::variantPath($media, (int) $width, (string) $format);
            }
        }

        return $paths;
    }
}
