<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Enums\MediaType;
use App\Exceptions\BusinessRuleException;
use App\Models\MarketActivity;
use App\Models\Media;
use Illuminate\Support\Collection;

/**
 * What a listing's photos must clear before renters see them.
 *
 * Enforced here rather than at upload for two reasons. Computing a hash or a
 * sharpness score needs a decode, which #114 deliberately moved off the request;
 * and rejecting mid-batch gives an agent uploading ten photos a confusing partial
 * failure. Publish is already where the platform decides (quota, publishing
 * rights), so it is where one clear, actionable answer belongs.
 *
 * **Every refusal names the offending photo.** "One of your photos is too small"
 * is not actionable when there are ten of them.
 *
 * The minimum photo count (#131) is checked first and on its own terms: it is a
 * product rule, not a quality heuristic, so the `media.gates.enabled` switch
 * does not turn it off.
 */
class ListingMediaGate
{
    /**
     * @throws BusinessRuleException when the listing has too few photos, or a photo would embarrass it
     */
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

    /**
     * At least `media.min_photos_to_publish` images (#131, decision D5).
     *
     * Counts every image on the listing and its property, **processed or not**,
     * unlike the quality checks below: refusing because a worker hasn't reached
     * an upload yet would make queue lag look like a rejected listing. Video
     * doesn't count, since a feed tile is a photo.
     *
     * The refusal carries the numbers in `meta` so the editor can say "add 2
     * more" rather than restate the rule.
     */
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

    /**
     * Photos with signals to judge.
     *
     * Video is excluded, and so is anything the pipeline has not reached: an
     * upload waiting on the queue has no signals, and refusing to publish because
     * a worker is behind would make queue lag indistinguishable from a rejected
     * listing.
     *
     * @return Collection<int, Media>
     */
    private function judgeable(MarketActivity $listing): Collection
    {
        $media = $listing->property?->media ?? collect();

        return $media
            ->merge($listing->media)
            ->filter(fn (Media $m): bool => $m->type === MediaType::IMAGE && $m->isProcessed())
            ->values();
    }

    /**
     * @param  Collection<int, Media>  $photos
     */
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

    /**
     * @param  Collection<int, Media>  $photos
     */
    private function assertSharpEnough(Collection $photos): void
    {
        $min = (float) config('media.gates.min_sharpness', 12.0);

        foreach ($photos as $photo) {
            /*
             * Null means the signal was never computed — an image processed before
             * this feature existed. Absence is not failure.
             */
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

    /**
     * The gate the weighted feed makes necessary.
     *
     * Tile size in search is driven by how many photos a listing has, so the
     * rational move for an agent becomes uploading the same room eight times. The
     * design creates the incentive; this closes it.
     *
     * Compared pairwise on Hamming distance rather than by equality: a duplicate
     * that has been rescaled or recompressed on the way in is a *near* match, and
     * an equality check would miss exactly the case worth catching. Pairwise is
     * O(n²) over at most ten photos, which is forty comparisons of two integers.
     *
     * @param  Collection<int, Media>  $photos
     */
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
