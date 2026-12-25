<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Jobs\Middleware\OnePhotoAtATime;
use App\Models\Media;
use App\Services\Media\MediaVisibilityService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SettlePhotoFiles implements ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public int $tries;

    public int $maxExceptions;

    public bool $countCrashesAsExceptions = true;

    public function __construct(public readonly Media $media)
    {
        $this->tries = (int) config('media.jobs.tries');
        $this->maxExceptions = count($this->backoff()) + 1;
        $this->afterCommit();
    }

    public function backoff(): array
    {
        return config('media.jobs.settle_backoff');
    }

    public function middleware(): array
    {
        return [new OnePhotoAtATime($this->media->uuid)];
    }

    public function handle(MediaVisibilityService $visibility): void
    {
        $visibility->settle($this->media);
    }
}
