<?php

declare(strict_types=1);

namespace App\Services\Wallet;

use App\Enums\WalletTransactionType;
use App\Models\Currency;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class WalletService
{
    /**
     * Get the user's wallet in the given currency, creating one lazily if absent.
     * Per-currency keying — a user can have one wallet per currency they transact in.
     */
    public function getOrCreateWallet(User $user, Currency $currency): Wallet
    {
        return Wallet::firstOrCreate(
            ['user_id' => $user->id, 'currency_id' => $currency->id],
            ['balance' => 0],
        );
    }

    /**
     * Get the user's wallet balance in the given currency.
     */
    public function getBalance(User $user, Currency $currency): Wallet
    {
        return $this->getOrCreateWallet($user, $currency);
    }

    /**
     * Credit the wallet (top-up from a completed payment).
     *
     * @return WalletTransaction The recorded ledger entry
     */
    public function credit(
        Wallet $wallet,
        string|float $amount,
        WalletTransactionType $type,
        ?string $description = null,
        ?Model $reference = null,
        ?array $metadata = null,
    ): WalletTransaction {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Credit amount must be positive.');
        }

        return DB::transaction(function () use ($wallet, $amount, $type, $description, $reference, $metadata) {
            /** @var Wallet $wallet */
            $wallet = Wallet::lockForUpdate()->find($wallet->id);

            if ($wallet->is_frozen) {
                throw new RuntimeException('Wallet is frozen. Contact support.');
            }

            $newBalance = bcadd((string) $wallet->balance, (string) $amount, 2);

            $wallet->update(['balance' => $newBalance]);

            return $wallet->transactions()->create([
                'type' => $type,
                'amount' => $amount,
                'balance_after' => $newBalance,
                'description' => $description,
                'reference_type' => $reference ? $reference->getMorphClass() : null,
                'reference_id' => $reference?->id,
                'metadata' => $metadata,
            ]);
        }, attempts: 3);
    }

    /**
     * Debit the wallet (withdrawal or escrow hold).
     *
     * @return WalletTransaction The recorded ledger entry
     */
    public function debit(
        Wallet $wallet,
        string|float $amount,
        WalletTransactionType $type,
        ?string $description = null,
        ?Model $reference = null,
        ?array $metadata = null,
    ): WalletTransaction {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Debit amount must be positive.');
        }

        return DB::transaction(function () use ($wallet, $amount, $type, $description, $reference, $metadata) {
            /** @var Wallet $wallet */
            $wallet = Wallet::lockForUpdate()->find($wallet->id);

            if ($wallet->is_frozen) {
                throw new RuntimeException('Wallet is frozen. Contact support.');
            }

            if (bccomp((string) $wallet->balance, (string) $amount, 2) < 0) {
                throw new RuntimeException('Insufficient balance.');
            }

            $newBalance = bcsub((string) $wallet->balance, (string) $amount, 2);

            $wallet->update(['balance' => $newBalance]);

            return $wallet->transactions()->create([
                'type' => $type,
                'amount' => $amount,
                'balance_after' => $newBalance,
                'description' => $description,
                'reference_type' => $reference ? $reference->getMorphClass() : null,
                'reference_id' => $reference?->id,
                'metadata' => $metadata,
            ]);
        }, attempts: 3);
    }

    /**
     * Get paginated transaction history for a wallet.
     *
     * @param  array<string, mixed>  $filters
     */
    public function getTransactions(Wallet $wallet, array $filters = []): LengthAwarePaginator
    {
        $query = $wallet->transactions()->latest();

        if (! empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        return $query->paginate(min((int) ($filters['per_page'] ?? 15), 100));
    }
}
