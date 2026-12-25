<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Enums\MarketActivityStatus;
use App\Jobs\SettlePhotoFiles;
use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Property;
use App\Services\Listing\CatalogueCache;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class MediaVisibilityService
{
    public function __construct(private MediaFiles $files, private CatalogueCache $catalogue) {}

    public function syncForListing(MarketActivity $listing): void
    {
        $this->request($listing, $listing->status === MarketActivityStatus::ACTIVE);

        if ($listing->property !== null) {
            $this->syncForProperty($listing->property);
        }
    }

    public function syncForProperty(Property $property): void
    {
        $this->request($property, $property->isLive());
    }

    public function syncForAgent(int $agentId): void
    {
        Property::query()
            ->where('owner_id', $agentId)
            ->chunkById(100, function ($properties): void {
                foreach ($properties as $property) {
                    $this->syncForProperty($property);
                }
            });
    }

    public function settle(Media $media): void
    {
        $visible = $this->shouldBeVisible($media);

        if ($media->files_pending_since === null || $visible === null) {
            return;
        }

        if (! $media->isPooled()) {
            $visible ? $this->showFiles($media) : $this->hideFiles($media);
        }

        DB::transaction(function () use ($media, $visible): void {
            $current = Media::query()->whereKey($media->getKey())->lockForUpdate()->first();

            if ($current === null) {
                return;
            }

            if ($this->shouldBeVisible($current) !== $visible) {
                $current->forceFill(['files_pending_since' => $current->files_pending_since ?? now()])->save();

                return;
            }

            $current->forceFill([
                'concealed_at' => $visible ? null : ($current->concealed_at ?? now()),
                'files_pending_since' => null,
            ])->save();
        });
    }

    public function retryWaiting(): int
    {
        $retried = 0;

        Media::query()
            ->where('files_pending_since', '<', now()->subMinutes((int) config('media.jobs.stale_after_minutes')))
            ->chunkById(100, function ($photos) use (&$retried): void {
                foreach ($photos as $photo) {
                    SettlePhotoFiles::dispatch($photo);
                    $retried++;
                }
            });

        return $retried;
    }

    private function request(Property|MarketActivity $owner, bool $visible): void
    {
        $changed = $visible
            ? $this->processedPhotosOf($owner)->whereNotNull('concealed_at')->update(['files_pending_since' => now()])
            : $this->processedPhotosOf($owner)
                ->where(fn (Builder $q) => $q->whereNull('concealed_at')->orWhereNotNull('files_pending_since'))
                ->update(['concealed_at' => now(), 'files_pending_since' => now()]);

        if ($changed === 0) {
            return;
        }

        $this->catalogue->bump(CatalogueCache::LISTINGS);

        $this->processedPhotosOf($owner)
            ->whereNotNull('files_pending_since')
            ->each(fn (Media $photo) => SettlePhotoFiles::dispatch($photo));
    }

    private function processedPhotosOf(Property|MarketActivity $owner): Builder
    {
        return Media::query()->whereMorphedTo('mediable', $owner)->whereNotNull('processed_at');
    }

    private function shouldBeVisible(Media $media): ?bool
    {
        $live = MarketActivity::query()->where('status', MarketActivityStatus::ACTIVE->value);

        return match ($media->mediable_type) {
            Property::class => $live->where('property_id', $media->mediable_id)->exists(),
            MarketActivity::class => $live->whereKey($media->mediable_id)->exists(),
            default => null,
        };
    }

    private function hideFiles(Media $media): void
    {
        foreach ($this->files->variantPaths($media) as $path) {
            $this->move($this->files->derivatives(), $path, $this->files->originals(), MediaFiles::CONCEALED_PREFIX.$path);
        }
    }

    private function showFiles(Media $media): void
    {
        foreach ($this->files->variantPaths($media) as $path) {
            $this->move($this->files->originals(), MediaFiles::CONCEALED_PREFIX.$path, $this->files->derivatives(), $path);
        }
    }

    private function move(Filesystem $from, string $source, Filesystem $to, string $target): void
    {
        if (! $from->exists($source)) {
            return;
        }

        $to->put($target, $from->get($source));
        $from->delete($source);
    }
}
