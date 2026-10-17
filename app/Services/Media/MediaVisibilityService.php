<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Enums\MarketActivityStatus;
use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Property;
use App\Services\Admin\AgentPublishingService;
use Illuminate\Support\Facades\Storage;

/**
 * Keeps served photos in step with what is actually on the market (#113).
 *
 * Before this, "taking a listing down" removed it from search and left every
 * photo serving at its original URL forever — for a revoked agent, a frozen
 * fraudster, a swept over-quota listing and a banned account alike. The
 * enforcement removed the listing and not the content.
 *
 * ## The rule is a reference count, not a status copy
 *
 * Photos hang off the **property**, and a property can carry several listings —
 * the same flat listed for rent and for sale. Concealing whenever *a* listing
 * leaves ACTIVE would blind a sibling listing that is live and innocent.
 *
 * So: **a file is concealed when nothing visible still points at it.** Property
 * media is visible while the property has at least one ACTIVE listing; media
 * attached directly to a listing follows that listing alone.
 *
 * ## Why this is called explicitly rather than observed
 *
 * A model observer would be the obvious mechanism and would silently miss the
 * most important path: {@see ListingTakedownService} deliberately uses one raw
 * `UPDATE … RETURNING` for correctness, and Eloquent events do not fire on bulk
 * statements. An observer here would give false confidence exactly where the
 * guarantee matters most.
 */
class MediaVisibilityService
{
    /**
     * Where concealed derivatives are parked on the private disk. Prefixed rather
     * than renamed so the public key can be rebuilt exactly on restore.
     */
    private const CONCEALED_PREFIX = 'concealed/';

    /**
     * Re-evaluate everything a listing's change could affect: its own media, and
     * the property's, whose visibility depends on all sibling listings.
     */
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

    /**
     * Property media is visible exactly while some listing on it is live.
     */
    public function syncForProperty(Property $property): void
    {
        $visible = $property->marketActivities()
            ->where('status', MarketActivityStatus::ACTIVE->value)
            ->exists();

        foreach ($property->media as $media) {
            $this->apply($media, $visible);
        }
    }

    /**
     * Re-evaluate every property this agent owns.
     *
     * Used by the bulk paths — revocation, the quota sweep, a ban — which change
     * many listings in one statement and cannot report per-property granularity.
     */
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
        // Nothing to move until the pipeline has produced derivatives. An upload
        // still waiting on the queue is not an error here.
        if (! $media->isProcessed()) {
            return;
        }

        $isConcealed = $media->concealed_at !== null;

        if ($shouldBeVisible === ! $isConcealed) {
            return;
        }

        $shouldBeVisible ? $this->reveal($media) : $this->conceal($media);
    }

    /**
     * Move derivatives off the public disk.
     *
     * Moved, not deleted: restoring a wrongly-suspected agent then costs a file
     * move rather than re-encoding their entire catalogue — which is the same
     * reasoning that makes {@see AgentPublishingService::restore()}
     * cheap enough to actually use.
     *
     * A pooled demo row shares its files with thousands of others, so hiding it
     * is the flag alone (Phase C1). `reveal()` needs no such guard: it only
     * restores files that a conceal parked, and a pooled conceal parks none.
     */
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

    /**
     * Every variant key for this image.
     *
     * Derived from the ladder rather than stored, which is what makes conceal and
     * reveal a fixed, predictable set of keys instead of a directory listing.
     *
     * @return list<string>
     */
    private function variantPaths(Media $media): array
    {
        $paths = [];

        // Deliberately the full configured ladder, not availableWidths(): a
        // concealed row reports no widths, so asking it would return nothing and
        // the reveal would restore nothing. Missing keys are skipped anyway.
        foreach ((array) config('media.widths') as $width) {
            foreach ((array) config('media.formats') as $format) {
                $paths[] = MediaPipeline::variantPath($media, (int) $width, (string) $format);
            }
        }

        return $paths;
    }
}
