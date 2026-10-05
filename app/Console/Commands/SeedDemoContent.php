<?php

declare(strict_types=1);

namespace App\Console\Commands;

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

    public function handle(DemoContentSeeder $seeder): int
    {
        if (app()->environment('production')) {
            $this->error('demo:seed must never run in production.');

            return self::FAILURE;
        }

        $seeder->setCount((int) $this->option('count'));
        $seeder->setCommand($this);
        $seeder->run();

        $this->info("Seeded {$this->option('count')} listings.");

        return self::SUCCESS;
    }
}
