<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\IdentityVerification;
use App\Services\Verification\IdentityPhotos;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class EraseIdentityPhotos implements ShouldQueue
{
    use Queueable;

    public int $tries;

    public function __construct(public readonly int $verificationId)
    {
        $this->tries = count($this->backoff()) + 1;
        $this->afterCommit();
    }

    public function backoff(): array
    {
        return config('media.jobs.delete_backoff');
    }

    public function handle(IdentityPhotos $photos): void
    {
        $verification = IdentityVerification::withTrashed()->find($this->verificationId);

        if ($verification !== null) {
            $photos->erase($verification);
        }
    }

    public function failed(): void
    {
        Log::error('Identity photos to erase are still in storage', ['verification_id' => $this->verificationId]);
    }
}
