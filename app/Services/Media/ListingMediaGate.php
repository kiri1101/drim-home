<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Enums\MediaType;
use App\Exceptions\BusinessRuleException;
use App\Models\MarketActivity;
use App\Models\Media;
use Illuminate\Support\Collection;

class ListingMediaGate
{
    public function assertPublishable(MarketActivity $listing): void
    {
        $this->assertEnoughPhotos($listing);

        if (! config('media.gates.enabled', true)) {
            return;
        }

        $photos = $this->judgeable($listing);

        if ($photos->isEmpty()) {
            return;
        }

        $this->assertLargeEnough($photos);
        $this->assertSharpEnough($photos);
        $this->assertNoNearDuplicates($photos);
    }

    private function assertEnoughPhotos(MarketActivity $listing): void
    {
        $required = (int) platform_setting('media.min_photos_to_publish', 3);

        $current = ($listing->property?->media ?? collect())
            ->merge($listing->media)
            ->filter(fn (Media $m): bool => $m->type === MediaType::IMAGE)
            ->count();

        if ($current >= $required) {
            return;
        }

        $missing = $required - $current;

        throw new BusinessRuleException(
            "This listing has {$current} ".($current === 1 ? 'photo' : 'photos')." and needs at least {$required} to be published. Add {$missing} more.",
            'LISTING_TOO_FEW_PHOTOS',
            ['required' => $required, 'current' => $current],
        );
    }

    private function judgeable(MarketActivity $listing): Collection
    {
        $media = $listing->property?->media ?? collect();

        return $media
            ->merge($listing->media)
            ->filter(fn (Media $m): bool => $m->type === MediaType::IMAGE && $m->isProcessed())
            ->values();
    }

    private function assertLargeEnough(Collection $photos): void
    {
        $min = (int) config('media.gates.min_long_edge', 800);

        foreach ($photos as $photo) {
            $longEdge = max((int) $photo->width, (int) $photo->height);

            if ($longEdge > 0 && $longEdge < $min) {
                throw new BusinessRuleException(
                    "Photo {$photo->uuid} is {$longEdge}px on its longest side. Listings need at least {$min}px so the photo stays sharp on a large screen.",
                    'LISTING_PHOTO_TOO_SMALL',
                );
            }
        }
    }

    private function assertSharpEnough(Collection $photos): void
    {
        $min = (float) config('media.gates.min_sharpness', 12.0);

        foreach ($photos as $photo) {
            if ($photo->sharpness === null) {
                continue;
            }

            if ((float) $photo->sharpness < $min) {
                throw new BusinessRuleException(
                    "Photo {$photo->uuid} is too blurred to publish. Retake it, or remove it from the listing.",
                    'LISTING_PHOTO_TOO_BLURRED',
                );
            }
        }
    }

    private function assertNoNearDuplicates(Collection $photos): void
    {
        $threshold = (int) config('media.gates.duplicate_distance', 6);
        $hashed = $photos->filter(fn (Media $m): bool => $m->perceptual_hash !== null)->values();

        for ($i = 0; $i < $hashed->count(); $i++) {
            for ($j = $i + 1; $j < $hashed->count(); $j++) {
                $a = $hashed[$i];
                $b = $hashed[$j];

                if (ImageSignature::distance($a->perceptual_hash, $b->perceptual_hash) > $threshold) {
                    continue;
                }

                throw new BusinessRuleException(
                    "Photos {$a->uuid} and {$b->uuid} are the same image. Remove one, or replace it with a different view.",
                    'LISTING_PHOTO_DUPLICATE',
                );
            }
        }
    }
}
