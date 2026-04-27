<?php

declare(strict_types=1);

namespace App\Services\Visit;

use App\Enums\WalletTransactionType;
use App\Models\Visit;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\Wallet\WalletService;

class EscrowService
{
    public function __construct(
        private WalletService $walletService,
    ) {}

    /**
     * Hold visit fee from renter's wallet.
     */
    public function hold(Wallet $renterWallet, Visit $visit): WalletTransaction
    {
        return $this->walletService->debit(
            wallet: $renterWallet,
            amount: $visit->visit_fee,
            type: WalletTransactionType::ESCROW_HOLD,
            description: "Visit fee held for visit #{$visit->uuid}",
            reference: $visit,
        );
    }

    /**
     * Release escrowed funds to the agent's wallet — same currency as the visit.
     */
    public function release(Visit $visit): WalletTransaction
    {
        $visit->loadMissing('currency');
        $agentWallet = $this->walletService->getOrCreateWallet($visit->agent, $visit->currency);

        return $this->walletService->credit(
            wallet: $agentWallet,
            amount: $visit->visit_fee,
            type: WalletTransactionType::ESCROW_RELEASE,
            description: "Visit fee released for visit #{$visit->uuid}",
            reference: $visit,
        );
    }

    /**
     * Refund escrowed funds back to the renter's wallet — same currency as the visit.
     */
    public function refund(Visit $visit): WalletTransaction
    {
        $visit->loadMissing('currency');
        $renterWallet = $this->walletService->getOrCreateWallet($visit->renter, $visit->currency);

        return $this->walletService->credit(
            wallet: $renterWallet,
            amount: $visit->visit_fee,
            type: WalletTransactionType::ESCROW_REFUND,
            description: "Visit fee refunded for visit #{$visit->uuid}",
            reference: $visit,
        );
    }
}
