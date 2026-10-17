<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Listing\CatalogueCache;
use Database\Seeders\DemoContentSeeder;
use Illuminate\Console\Command;

/**
 * Seeds the demo catalogue at a chosen size.
 *
 * Volume is an option rather than a constant because the point of this data is
 * to make query plans measurable: 5,000 is the realistic launch catalogue, and
 * re-running at 50,000 is how the plan-shape assertion gets checked against a
 * volume where PostgreSQL may legitimately choose differently.
 */
class SeedDemoContent extends Command
{
    protected $signature = 'demo:seed {--count=5000 : How many listings to create}';

    protected $description = 'Seed the dev-only demo catalogue';

    /**
     * Refuse production and a malformed count before anything is written.
     *
     * The count is validated rather than cast: `(int) 'abc'` and `(int) '-5'`
     * would quietly seed the agents and no listings, and report success.
     */
    public function handle(DemoContentSeeder $seeder, CatalogueCache $catalogue): int
    {
        if (app()->environment('production')) {
            $this->error('demo:seed must never run in production.');

            return self::FAILURE;
        }

        $count = filter_var($this->option('count'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if ($count === false) {
            $this->error('--count must be a whole number of at least 1.');

            return self::INVALID;
        }

        $seeder->setCount($count);
        $seeder->setCommand($this);
        // One cache bump for the whole catalogue, not one per row (Phase C1).
        $catalogue->batch(fn () => $seeder->run());

        // The pooled photos need their variants; existing ones are kept.
        $this->call('demo:photos');

        $this->info("Seeded {$count} listings.");

        return self::SUCCESS;
    }
}
