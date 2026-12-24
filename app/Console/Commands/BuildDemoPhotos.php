<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Media\MediaPipeline;
use Database\Seeders\Support\DemoPhotoPool;
use Illuminate\Console\Command;

class BuildDemoPhotos extends Command
{
    protected $signature = 'demo:photos';

    protected $description = 'Build the demo photo pool\'s variants (dev only)';

    public function handle(MediaPipeline $pipeline): int
    {
        if (app()->environment('production')) {
            $this->error('demo:photos must never run in production.');

            return self::FAILURE;
        }

        $written = 0;

        foreach (array_keys(DemoPhotoPool::photos()) as $key) {
            $written += $pipeline->buildPoolVariants($key, DemoPhotoPool::sourcePath($key));
        }

        $this->info("Demo photo pool ready: {$written} files written.");

        return self::SUCCESS;
    }
}
