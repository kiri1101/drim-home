<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\MediaType;
use App\Exceptions\Media\UnprocessableImageException;
use App\Jobs\Middleware\OnePhotoAtATime;
use App\Models\Media;
use App\Services\Media\MediaFiles;
use App\Services\Media\MediaPipeline;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class ProcessMediaUpload implements ShouldQueue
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
    }

    public function backoff(): array
    {
        return config('media.jobs.process_backoff');
    }

    public function middleware(): array
    {
        return [new OnePhotoAtATime($this->media->uuid)];
    }

    public function handle(MediaPipeline $pipeline, MediaFiles $files): void
    {
        $media = $this->media->fresh();

        if ($media === null) {
            $files->delete($this->media);

            return;
        }

        try {
            $pipeline->process($media);
        } catch (UnprocessableImageException $e) {
            Log::warning('Media upload could not be processed', [
                'media_uuid' => $this->media->uuid,
                'reason' => $e->getMessage(),
            ]);

            $this->fail($e);

            return;
        }

        $current = $this->media->fresh();

        if ($current === null) {
            $files->delete($this->media);

            return;
        }

        if ($current->type === MediaType::IMAGE && ! $current->isProcessed()) {
            $this->failed();
        }
    }

    public function failed(): void
    {
        Media::query()
            ->whereKey($this->media->getKey())
            ->whereNull('processed_at')
            ->update(['processing_failed_at' => now()]);
    }

    public function uniqueId(): string
    {
        return $this->media->uuid;
    }
}
