<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Wallet;

use App\Enums\WalletTransactionType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Wallet\TopUpRequest;
use App\Http\Requests\Wallet\TransactionHistoryRequest;
use App\Http\Requests\Wallet\WithdrawalRequest;
use App\Http\Resources\V1\WalletResource;
use App\Http\Resources\V1\WalletTransactionResource;
use App\Models\WalletTransaction;
use App\Services\Wallet\PaymentService;
use App\Services\Wallet\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WalletController extends Controller
{
    public function __construct(
        private WalletService $walletService,
        private PaymentService $paymentService,
    ) {}

    /**
     * Get the authenticated user's wallet balance.
     */
    public function balance(Request $request): JsonResponse
    {
        $wallet = $this->walletService->getOrCreateWallet($request->user());

        return response()->json([
            'data' => new WalletResource($wallet),
        ]);
    }

    /**
     * Get paginated transaction history for the user's wallet.
     */
    public function transactions(TransactionHistoryRequest $request): JsonResponse
    {
        $wallet = $this->walletService->getOrCreateWallet($request->user());
        $transactions = $this->walletService->getTransactions($wallet, $request->validated());

        return response()->json(
            WalletTransactionResource::collection($transactions)->response()->getData(true),
        );
    }

    /**
     * Initialize a wallet top-up via CinetPay.
     */
    public function topUp(TopUpRequest $request): JsonResponse
    {
        $result = $this->paymentService->initializeTopUp($request->user(), $request->validated());

        return response()->json([
            'data' => $result,
        ]);
    }

    /**
     * Request a withdrawal from the wallet (5-minute cooldown between withdrawals).
     */
    public function withdraw(WithdrawalRequest $request): JsonResponse
    {
        $wallet = $this->walletService->getOrCreateWallet($request->user());

        $recentWithdrawal = WalletTransaction::where('wallet_id', $wallet->id)
            ->where('type', WalletTransactionType::WITHDRAWAL)
            ->where('created_at', '>=', now()->subMinutes(5))
            ->exists();

        if ($recentWithdrawal) {
            return response()->json([
                'message' => 'Please wait at least 5 minutes between withdrawal requests.',
            ], 429);
        }

        $transaction = $this->walletService->debit(
            wallet: $wallet,
            amount: (float) $request->validated('amount'),
            type: WalletTransactionType::WITHDRAWAL,
            description: 'Withdrawal to '.$request->validated('phone_number'),
            metadata: ['phone_number' => $request->validated('phone_number')],
        );

        return response()->json([
            'data' => new WalletTransactionResource($transaction),
            'message' => 'Withdrawal request submitted.',
        ]);
    }
}
