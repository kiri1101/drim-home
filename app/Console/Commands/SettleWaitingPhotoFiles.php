<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Media\MediaVisibilityService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class SettleWaitingPhotoFiles extends Command
{
    protected $signature = 'media:settle-files';

    protected $description = 'Retry photos whose files did not follow their listing in time';

    public function handle(MediaVisibilityService $visibility): int
    {
        $retried = $visibility->retryWaiting();

        if ($retried > 0) {
            Log::warning('Photo files were still waiting to be hidden or shown', ['photos' => $retried]);
        }

        $this->info("Retried {$retried} photo(s).");

        return self::SUCCESS;
    }
}
