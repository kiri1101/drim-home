<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Retention\DataRetention;
use App\Services\Retention\RetentionPeriods;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

#[Signature('data:erase-expired {--dry-run : Count what would be erased, and erase nothing}')]
#[Description('Erase the data whose retention period is over.')]
class EraseExpiredData extends Command
{
    public function handle(DataRetention $retention, RetentionPeriods $periods): int
    {
        $invalid = $periods->invalid();

        if ($invalid !== []) {
            $this->error('Nothing was erased. These periods must be at least one day: '.implode(', ', $invalid).'.');

            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            foreach ($retention->count() as $name => $count) {
                $this->line("{$name}: {$count}");
            }

            return self::SUCCESS;
        }

        if (! config('retention.enabled')) {
            $this->info('Erasing is switched off (RETENTION_ENABLED).');

            return self::SUCCESS;
        }

        $results = $retention->erase();

        foreach ($results as $name => $result) {
            $this->line("{$name}: {$result['erased']} erased, {$result['failed']} failed");
        }

        Log::info('Expired data erased', $results);

        return array_sum(array_column($results, 'failed')) === 0 ? self::SUCCESS : self::FAILURE;
    }
}
