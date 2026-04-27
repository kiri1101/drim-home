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
use App\Models\Currency;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Wallet\PaymentService;
use App\Services\Wallet\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class WalletController extends Controller
{
    public function __construct(
        private WalletService $walletService,
        private PaymentService $paymentService,
    ) {}

    /**
     * Get the authenticated user's default-currency wallet balance.
     */
    public function balance(Request $request): JsonResponse
    {
        $user = $request->user();
        $currency = $this->resolveCurrency($user);
        $wallet = $this->walletService->getOrCreateWallet($user, $currency);
        $wallet->loadMissing('currency');

        return response()->json([
            'data' => new WalletResource($wallet),
        ]);
    }

    /**
     * Get paginated transaction history for the user's default-currency wallet.
     */
    public function transactions(TransactionHistoryRequest $request): JsonResponse
    {
        $user = $request->user();
        $currency = $this->resolveCurrency($user);
        $wallet = $this->walletService->getOrCreateWallet($user, $currency);
        $transactions = $this->walletService->getTransactions($wallet, $request->validated());

        return response()->json(
            WalletTransactionResource::collection($transactions)->response()->getData(true),
        );
    }

    /**
     * Initialize a wallet top-up via the gateway resolved for the user's
     * country and default currency.
     */
    public function topUp(TopUpRequest $request): JsonResponse
    {
        $user = $request->user();
        $currency = $this->resolveCurrency($user);
        $result = $this->paymentService->initializeTopUp($user, $currency, $request->validated());

        return response()->json([
            'data' => $result,
        ]);
    }

    /**
     * Request a withdrawal from the wallet (5-minute cooldown between withdrawals).
     */
    public function withdraw(WithdrawalRequest $request): JsonResponse
    {
        $user = $request->user();
        $currency = $this->resolveCurrency($user);
        $wallet = $this->walletService->getOrCreateWallet($user, $currency);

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

    /**
     * Resolve the user's default currency from their profile country.
     * After Phase 5.5 every signup gets a country_id, so this should always succeed.
     */
    private function resolveCurrency(User $user): Currency
    {
        $user->loadMissing('profile.country.defaultCurrency');

        $currency = $user->profile?->country?->defaultCurrency;

        if (! $currency) {
            throw new RuntimeException('User profile is missing a country with a default currency — cannot resolve wallet currency.');
        }

        return $currency;
    }
}
