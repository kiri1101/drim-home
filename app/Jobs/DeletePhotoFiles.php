<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Jobs\Middleware\OnePhotoAtATime;
use App\Services\Media\MediaFiles;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DeletePhotoFiles implements ShouldQueue
{
    use Queueable;

    public int $tries;

    public int $maxExceptions;

    public function __construct(public readonly string $photoUuid, public readonly array $pathsByDisk)
    {
        $this->tries = (int) config('media.jobs.tries');
        $this->maxExceptions = count($this->backoff()) + 1;
        $this->afterCommit();
    }

    public function backoff(): array
    {
        return config('media.jobs.delete_backoff');
    }

    public function middleware(): array
    {
        return [new OnePhotoAtATime($this->photoUuid)];
    }

    public function handle(MediaFiles $files): void
    {
        $files->remove($this->pathsByDisk);
    }
}
