<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\MediaType;
use App\Exceptions\Media\UnprocessableImageException;
use App\Models\Media;
use App\Services\Media\MediaFiles;
use App\Services\Media\MediaPipeline;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class ProcessMediaUpload implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [10, 60];

    public function __construct(public readonly Media $media) {}

    public function handle(MediaPipeline $pipeline, MediaFiles $files): void
    {
        try {
            $pipeline->process($this->media);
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
