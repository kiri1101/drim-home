<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Enums\MediaType;
use App\Enums\PhotoProblem;
use App\Exceptions\BusinessRuleException;
use App\Models\MarketActivity;
use App\Models\Media;
use Illuminate\Support\Collection;

class ListingMediaGate
{
    public function assertPublishable(MarketActivity $listing): void
    {
        $photos = $this->photosOf($listing);

        $this->assertEnoughPhotos($photos->count());

        $problems = $this->problems($photos);

        foreach (PhotoProblem::cases() as $kind) {
            foreach ($problems as $uuid => $found) {
                if ($found['problem'] === $kind) {
                    throw new BusinessRuleException(
                        $this->explain($photos->firstWhere('uuid', $uuid), $found),
                        $kind->errorCode(),
                        ['photos' => $this->describe($problems)],
                    );
                }
            }
        }
    }

    public function photosOf(MarketActivity $listing): Collection
    {
        return $this->photosAmong(($listing->property?->media ?? collect())->merge($listing->media));
    }

    public function photosAmong(Collection $media): Collection
    {
        return $media
            ->filter(fn (Media $m): bool => $m->type === MediaType::IMAGE)
            ->sortBy([['order', 'asc'], ['id', 'asc']])
            ->values();
    }

    public function problems(Collection $photos): array
    {
        $qualityChecks = (bool) config('media.gates.enabled', true);
        $problems = [];
        $compared = [];

        foreach ($photos as $photo) {
            $original = $qualityChecks && $photo->isProcessed() ? $this->firstLookalike($photo, $compared) : null;
            $problem = $this->unavailable($photo)
                ?? ($qualityChecks ? $this->poorQuality($photo) : null)
                ?? ($original === null ? null : PhotoProblem::DUPLICATE);

            if ($photo->isProcessed()) {
                $compared[] = $photo;
            }

            if ($problem !== null) {
                $problems[$photo->uuid] = [
                    'problem' => $problem,
                    'duplicate_of' => $problem === PhotoProblem::DUPLICATE ? $original?->uuid : null,
                ];
            }
        }

        return $problems;
    }

    public function summary(Collection $photos): array
    {
        $problems = collect($this->problems($photos));
        $processing = $problems->where('problem', PhotoProblem::PROCESSING)->count();

        return [
            'required' => $this->required(),
            'current' => $photos->count(),
            'processing' => $processing,
            'to_fix' => $problems->count() - $processing,
        ];
    }

    private function required(): int
    {
        return (int) platform_setting('media.min_photos_to_publish', 3);
    }

    private function assertEnoughPhotos(int $current): void
    {
        $required = $this->required();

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

    private function unavailable(Media $photo): ?PhotoProblem
    {
        return match (true) {
            $photo->isProcessed() => null,
            $photo->processing_failed_at !== null => PhotoProblem::UNREADABLE,
            default => PhotoProblem::PROCESSING,
        };
    }

    private function poorQuality(Media $photo): ?PhotoProblem
    {
        $longEdge = $this->longEdge($photo);

        if ($longEdge > 0 && $longEdge < $this->minLongEdge()) {
            return PhotoProblem::TOO_SMALL;
        }

        if ($photo->sharpness !== null && (float) $photo->sharpness < (float) config('media.gates.min_sharpness', 12.0)) {
            return PhotoProblem::TOO_BLURRED;
        }

        return null;
    }

    private function firstLookalike(Media $photo, array $earlier): ?Media
    {
        if ($photo->perceptual_hash === null) {
            return null;
        }

        $threshold = (int) config('media.gates.duplicate_distance', 6);

        foreach ($earlier as $candidate) {
            if ($candidate->perceptual_hash !== null
                && ImageSignature::distance($candidate->perceptual_hash, $photo->perceptual_hash) <= $threshold) {
                return $candidate;
            }
        }

        return null;
    }

    private function longEdge(Media $photo): int
    {
        return max((int) $photo->width, (int) $photo->height);
    }

    private function minLongEdge(): int
    {
        return (int) config('media.gates.min_long_edge', 800);
    }

    private function explain(Media $photo, array $found): string
    {
        return match ($found['problem']) {
            PhotoProblem::UNREADABLE => "Photo {$photo->uuid} could not be read. Remove it, or upload it again.",
            PhotoProblem::PROCESSING => 'Some photos are still being prepared. Try again in a moment.',
            PhotoProblem::TOO_SMALL => "Photo {$photo->uuid} is {$this->longEdge($photo)}px on its longest side. Listings need at least {$this->minLongEdge()}px so the photo stays sharp on a large screen.",
            PhotoProblem::TOO_BLURRED => "Photo {$photo->uuid} is too blurred to publish. Retake it, or remove it from the listing.",
            PhotoProblem::DUPLICATE => "Photos {$found['duplicate_of']} and {$photo->uuid} are the same image. Remove one, or replace it with a different view.",
        };
    }

    private function describe(array $problems): array
    {
        return collect($problems)
            ->map(fn (array $found, string $uuid): array => [
                'id' => $uuid,
                'problem' => $found['problem']->value,
                'duplicate_of' => $found['duplicate_of'],
            ])
            ->values()
            ->all();
    }
}
