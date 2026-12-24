<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Exceptions\Media\UnprocessableImageException;
use App\Models\Media;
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

    public function handle(MediaPipeline $pipeline): void
    {
        try {
            $pipeline->process($this->media);
        } catch (UnprocessableImageException $e) {
            Log::warning('Media upload could not be processed', [
                'media_uuid' => $this->media->uuid,
                'reason' => $e->getMessage(),
            ]);

            $this->fail($e);
        }
    }

    public function uniqueId(): string
    {
        return $this->media->uuid;
    }
}
