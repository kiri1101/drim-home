<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\VisitStatus;
use App\Models\Visit;
use App\Services\Visit\BookingPaymentService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Cancels visits stuck in AWAITING_PAYMENT past `visits.payment_timeout_minutes`
 * and frees the listing slot. Marks the linked PaymentTransaction CANCELLED.
 *
 * Idempotent — only acts on rows still in AWAITING_PAYMENT (cancelAbandoned
 * re-checks inside the row lock). Safe to run on any cadence; the scheduler
 * fires it every 5 minutes by default.
 */
#[Signature('visits:cancel-abandoned-payments')]
#[Description('Cancel visits that never completed payment within the configured timeout.')]
class CancelAbandonedBookingPayments extends Command
{
    public function handle(BookingPaymentService $bookingPaymentService): int
    {
        $timeoutMinutes = (int) config('visits.payment_timeout_minutes');
        $cutoff = now()->subMinutes($timeoutMinutes);

        $abandoned = Visit::where('status', VisitStatus::AWAITING_PAYMENT)
            ->where('created_at', '<', $cutoff)
            ->get();

        if ($abandoned->isEmpty()) {
            $this->info('No abandoned booking payments to cancel.');

            return self::SUCCESS;
        }

        $cancelled = 0;

        foreach ($abandoned as $visit) {
            $bookingPaymentService->cancelAbandoned($visit);
            $cancelled++;
        }

        $this->info("Cancelled {$cancelled} abandoned booking payment(s).");

        return self::SUCCESS;
    }
}
