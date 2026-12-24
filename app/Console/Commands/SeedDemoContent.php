<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Listing\CatalogueCache;
use Database\Seeders\DemoContentSeeder;
use Illuminate\Console\Command;

class SeedDemoContent extends Command
{
    protected $signature = 'demo:seed {--count=5000 : How many listings to create}';

    protected $description = 'Seed the dev-only demo catalogue';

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
        $catalogue->batch(fn () => $seeder->run());

        $this->call('demo:photos');

        $this->info("Seeded {$count} listings.");

        return self::SUCCESS;
    }
}
