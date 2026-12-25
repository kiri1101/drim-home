<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Media\MediaPipeline;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DiscardAbandonedPhotoCopies implements ShouldQueue
{
    use Queueable;

    public function handle(MediaPipeline $pipeline): void
    {
        $pipeline->discardAbandonedCopies();
    }
}
