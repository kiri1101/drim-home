<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\EscrowStatus;
use App\Enums\VisitStatus;
use App\Models\Visit;
use App\Services\Visit\EscrowService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

#[Signature('escrow:process-deadlines')]
#[Description('Process visits past their escrow deadline using silence-is-consent rules')]
class ProcessEscrowDeadlines extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(EscrowService $escrowService): int
    {
        $processed = 0;
        $errors = 0;

        Visit::query()
            ->where('escrow_deadline_at', '<=', now())
            ->whereIn('escrow_status', [EscrowStatus::PAID, EscrowStatus::CONFIRMED])
            ->whereNotIn('status', [
                VisitStatus::COMPLETED,
                VisitStatus::CANCELLED,
                VisitStatus::EXPIRED,
            ])
            ->chunkById(100, function ($visits) use ($escrowService, &$processed, &$errors): void {
                foreach ($visits as $visit) {
                    try {
                        DB::transaction(function () use ($visit, $escrowService): void {
                            /** @var Visit $visit */
                            $visit = Visit::lockForUpdate()->find($visit->id);

                            // Silence rules: agent confirmed + renter silent → release to agent
                            if ($visit->agent_confirmed_at !== null && $visit->renter_confirmed_at === null) {
                                $escrowService->release($visit);
                                $visit->update([
                                    'status' => VisitStatus::COMPLETED,
                                    'escrow_status' => EscrowStatus::COMPLETED,
                                ]);

                                return;
                            }

                            // All other cases → refund to renter
                            $escrowService->refund($visit);
                            $visit->update([
                                'status' => VisitStatus::EXPIRED,
                                'escrow_status' => EscrowStatus::EXPIRED,
                            ]);
                        }, attempts: 3);

                        $processed++;
                    } catch (\Throwable $e) {
                        $errors++;
                        Log::error("Failed to process escrow deadline for visit #{$visit->uuid}", [
                            'visit_id' => $visit->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            });

        $this->info("Processed {$processed} visit(s). Errors: {$errors}.");

        return $errors > 0 ? self::FAILURE : self::SUCCESS;
    }
}
