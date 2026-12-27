<?php

declare(strict_types=1);

namespace App\Services\Retention\Rules;

use App\Jobs\DeletePhotoFiles;
use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Property;
use App\Services\Media\MediaFiles;
use App\Services\Retention\OpenCases;
use App\Services\Retention\RetentionPeriods;
use App\Services\Retention\RetentionRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class DeletedPhotosRule extends RetentionRule
{
    public function __construct(
        RetentionPeriods $periods,
        private OpenCases $openCases,
        private MediaFiles $files,
    ) {
        parent::__construct($periods);
    }

    public function name(): string
    {
        return 'photos of deleted properties';
    }

    public function due(): Builder
    {
        $cutoff = $this->periods->cutoff('deleted');

        return Media::query()->where(fn (Builder $photo): Builder => $photo
            ->where(fn (Builder $ofProperty): Builder => $ofProperty
                ->where('mediable_type', Property::class)
                ->whereIn('mediable_id', Property::onlyTrashed()
                    ->select('id')
                    ->where('deleted_at', '<=', $cutoff)
                    ->whereDoesntHave('marketActivities', fn (Builder $listing): Builder => $listing->withTrashed()
                        ->whereIn('id', $this->openCases->reportedListings()))))
            ->orWhere(fn (Builder $ofListing): Builder => $ofListing
                ->where('mediable_type', MarketActivity::class)
                ->whereIn('mediable_id', MarketActivity::onlyTrashed()
                    ->select('id')
                    ->where('deleted_at', '<=', $cutoff)
                    ->whereNotIn('id', $this->openCases->reportedListings()))));
    }

    public function erase(Model $record): void
    {
        $record->delete();

        DeletePhotoFiles::dispatch($record->uuid, $this->files->pathsByDisk($record));
    }
}
