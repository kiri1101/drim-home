<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Media\MediaPipeline;
use Database\Seeders\Support\DemoPhotoPool;
use Illuminate\Console\Command;

/**
 * Builds the demo photo pool's variants on the derivatives disk (Phase C1).
 *
 * The originals are committed (`database/seeders/demo-photos/`); the variants
 * never are. They are built here by the production pipeline, so demo pages
 * show exactly what an upload would produce. `demo:seed` runs this; CI caches
 * the result, keyed on the originals.
 */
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
