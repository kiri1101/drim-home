<?php

declare(strict_types=1);

namespace App\Jobs\Middleware;

use Closure;
use Illuminate\Support\Facades\Cache;

class OnePhotoAtATime
{
    public function __construct(private string $photoUuid) {}

    public function handle(object $job, Closure $next): void
    {
        $lock = Cache::store(config('cache.limiter'))
            ->lock("photo-files:{$this->photoUuid}", (int) config('media.jobs.lock_seconds'));

        if (! $lock->get()) {
            $job->release((int) config('media.jobs.lock_wait_seconds'));

            return;
        }

        try {
            $next($job);
        } finally {
            $lock->release();
        }
    }
}
