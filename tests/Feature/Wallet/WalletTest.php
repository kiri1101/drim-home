<?php

declare(strict_types=1);

use App\Enums\PaymentStatus;
use App\Enums\WalletTransactionType;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\Wallet\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

/**
 * Post a webhook request with a valid HMAC signature.
 */
function postWebhook(TestCase $test, array $payload): TestResponse
{
    config(['services.cinetpay.secret_key' => 'test-webhook-secret']);

    $body = json_encode($payload);
    $signature = hash_hmac('sha256', $body, 'test-webhook-secret');

    return $test->postJson('/api/v1/payments/webhook', $payload, [
        'X-CinetPay-Signature' => $signature,
    ]);
}

// ── Balance endpoint ──────────────────────────────────────────────

it('returns wallet balance for authenticated user', function () {
    $user = User::factory()->create();
    Wallet::factory()->withBalance(25000)->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)->getJson('/api/v1/wallet/balance');

    $response->assertOk()
        ->assertJsonPath('data.balance', '25000.00')
        ->assertJsonPath('data.currency.iso_code', 'XAF')
        ->assertJsonPath('data.currency.symbol', 'FCFA')
        ->assertJsonPath('data.is_frozen', false);
});

it('creates wallet on first balance check if none exists', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->getJson('/api/v1/wallet/balance');

    $response->assertOk()
        ->assertJsonPath('data.balance', '0.00');

    $this->assertDatabaseHas('wallets', [
        'user_id' => $user->id,
        'balance' => '0.00',
    ]);
});

it('requires authentication for wallet balance', function () {
    $this->getJson('/api/v1/wallet/balance')->assertUnauthorized();
});

// ── Transaction history ───────────────────────────────────────────

it('returns paginated transaction history', function () {
    $user = User::factory()->create();
    $wallet = Wallet::factory()->create(['user_id' => $user->id]);

    WalletTransaction::factory()->count(5)->create(['wallet_id' => $wallet->id]);

    $response = $this->actingAs($user)->getJson('/api/v1/wallet/transactions');

    $response->assertOk()
        ->assertJsonCount(5, 'data')
        ->assertJsonStructure([
            'data' => [['id', 'type', 'type_label', 'amount', 'balance_after', 'description', 'created_at']],
            'links',
            'meta',
        ]);
});

it('filters transactions by type', function () {
    $user = User::factory()->create();
    $wallet = Wallet::factory()->create(['user_id' => $user->id]);

    WalletTransaction::factory()->topup()->count(3)->create(['wallet_id' => $wallet->id]);
    WalletTransaction::factory()->withdrawal()->count(2)->create(['wallet_id' => $wallet->id]);

    $response = $this->actingAs($user)->getJson('/api/v1/wallet/transactions?type=topup');

    $response->assertOk()
        ->assertJsonCount(3, 'data');
});

it('requires authentication for transaction history', function () {
    $this->getJson('/api/v1/wallet/transactions')->assertUnauthorized();
});

// ── Top-up ────────────────────────────────────────────────────────

it('initializes a top-up payment', function () {
    Http::fake([
        '*/payment' => Http::response([
            'code' => '201',
            'message' => 'CREATED',
            'data' => [
                'payment_url' => 'https://checkout.cinetpay.com/payment/test-123',
            ],
        ]),
    ]);

    $user = User::factory()->create();
    Wallet::factory()->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)->postJson('/api/v1/wallet/top-up', [
        'amount' => 5000,
    ]);

    $response->assertOk()
        ->assertJsonStructure(['data' => ['payment_url', 'payment_transaction_id']]);

    $this->assertDatabaseHas('payment_transactions', [
        'user_id' => $user->id,
        'amount' => '5000.00',
        'status' => PaymentStatus::PROCESSING->value,
    ]);
});

it('validates top-up amount minimum', function () {
    $user = User::factory()->create();
    Wallet::factory()->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)->postJson('/api/v1/wallet/top-up', [
        'amount' => 50,
    ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors('amount');
});

it('validates top-up amount maximum', function () {
    $user = User::factory()->create();
    Wallet::factory()->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)->postJson('/api/v1/wallet/top-up', [
        'amount' => 2000000,
    ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors('amount');
});

it('requires amount for top-up', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->postJson('/api/v1/wallet/top-up', []);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors('amount');
});

// ── Withdrawal ────────────────────────────────────────────────────

it('processes a withdrawal request', function () {
    $user = User::factory()->create();
    $wallet = Wallet::factory()->withBalance(50000)->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)->postJson('/api/v1/wallet/withdraw', [
        'amount' => 10000,
        'phone_number' => '237655000000',
    ]);

    $response->assertOk()
        ->assertJsonPath('data.type', WalletTransactionType::WITHDRAWAL->value)
        ->assertJsonPath('data.amount', '10000.00')
        ->assertJsonPath('message', 'Withdrawal request submitted.');

    $wallet->refresh();
    expect($wallet->balance)->toBe('40000.00');
});

it('rejects withdrawal with insufficient balance', function () {
    $user = User::factory()->create();
    Wallet::factory()->withBalance(1000)->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)->postJson('/api/v1/wallet/withdraw', [
        'amount' => 5000,
        'phone_number' => '237655000000',
    ]);

    $response->assertInternalServerError();
});

it('rejects withdrawal from frozen wallet', function () {
    $user = User::factory()->create();
    Wallet::factory()->withBalance(50000)->frozen()->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)->postJson('/api/v1/wallet/withdraw', [
        'amount' => 5000,
        'phone_number' => '237655000000',
    ]);

    $response->assertInternalServerError();
});

it('validates withdrawal minimum amount', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->postJson('/api/v1/wallet/withdraw', [
        'amount' => 100,
        'phone_number' => '237655000000',
    ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors('amount');
});

it('requires phone number for withdrawal', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->postJson('/api/v1/wallet/withdraw', [
        'amount' => 5000,
    ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors('phone_number');
});

// ── CinetPay Webhook ──────────────────────────────────────────────

it('processes a successful payment webhook', function () {
    Http::fake([
        '*/payment/check' => Http::response([
            'code' => '00',
            'data' => [
                'status' => 'ACCEPTED',
                'payment_method' => 'MTN',
                'amount' => 10000,
            ],
        ]),
    ]);

    $user = User::factory()->create();
    $wallet = Wallet::factory()->withBalance(0)->create(['user_id' => $user->id]);

    $payment = PaymentTransaction::factory()->create([
        'user_id' => $user->id,
        'wallet_id' => $wallet->id,
        'gateway_transaction_id' => 'DH-TEST123',
        'amount' => 10000,
        'status' => PaymentStatus::PROCESSING,
    ]);

    $response = postWebhook($this, [
        'cpm_trans_id' => 'DH-TEST123',
    ]);

    $response->assertOk();

    $payment->refresh();
    expect($payment->status)->toBe(PaymentStatus::COMPLETED);

    $wallet->refresh();
    expect($wallet->balance)->toBe('10000.00');

    $this->assertDatabaseHas('wallet_transactions', [
        'wallet_id' => $wallet->id,
        'type' => WalletTransactionType::TOPUP->value,
        'amount' => '10000.00',
    ]);
});

it('handles failed payment webhook', function () {
    Http::fake([
        '*/payment/check' => Http::response([
            'code' => '00',
            'data' => [
                'status' => 'REFUSED',
                'payment_method' => 'VISA',
            ],
        ]),
    ]);

    $user = User::factory()->create();
    $wallet = Wallet::factory()->create(['user_id' => $user->id]);

    PaymentTransaction::factory()->create([
        'user_id' => $user->id,
        'wallet_id' => $wallet->id,
        'gateway_transaction_id' => 'DH-FAIL456',
        'amount' => 5000,
        'status' => PaymentStatus::PROCESSING,
    ]);

    $response = postWebhook($this, [
        'cpm_trans_id' => 'DH-FAIL456',
    ]);

    $response->assertOk();

    $this->assertDatabaseHas('payment_transactions', [
        'gateway_transaction_id' => 'DH-FAIL456',
        'status' => PaymentStatus::FAILED->value,
    ]);

    // Wallet balance should not change
    $wallet->refresh();
    expect($wallet->balance)->toBe('0.00');
});

it('ignores webhook for already completed payment', function () {
    Http::fake();

    $user = User::factory()->create();
    $wallet = Wallet::factory()->withBalance(10000)->create(['user_id' => $user->id]);

    PaymentTransaction::factory()->completed()->create([
        'user_id' => $user->id,
        'wallet_id' => $wallet->id,
        'gateway_transaction_id' => 'DH-DONE789',
        'amount' => 10000,
    ]);

    $response = postWebhook($this, [
        'cpm_trans_id' => 'DH-DONE789',
    ]);

    $response->assertOk();

    // No HTTP call to CinetPay verify endpoint
    Http::assertNothingSent();
});

it('ignores webhook with unknown transaction id', function () {
    $response = postWebhook($this, [
        'cpm_trans_id' => 'UNKNOWN-ID',
    ]);

    $response->assertOk();
});

// ── WalletService unit-level tests ────────────────────────────────

it('credits a wallet correctly', function () {
    $wallet = Wallet::factory()->withBalance(5000)->create();

    $service = app(WalletService::class);
    $transaction = $service->credit($wallet, 3000, WalletTransactionType::TOPUP, 'Test credit');

    $wallet->refresh();
    expect($wallet->balance)->toBe('8000.00');
    expect($transaction->balance_after)->toBe('8000.00');
    expect($transaction->type)->toBe(WalletTransactionType::TOPUP);
});

it('debits a wallet correctly', function () {
    $wallet = Wallet::factory()->withBalance(10000)->create();

    $service = app(WalletService::class);
    $transaction = $service->debit($wallet, 4000, WalletTransactionType::WITHDRAWAL, 'Test debit');

    $wallet->refresh();
    expect($wallet->balance)->toBe('6000.00');
    expect($transaction->balance_after)->toBe('6000.00');
    expect($transaction->type)->toBe(WalletTransactionType::WITHDRAWAL);
});

it('prevents negative credit amount', function () {
    $wallet = Wallet::factory()->create();

    $service = app(WalletService::class);
    $service->credit($wallet, -100, WalletTransactionType::TOPUP);
})->throws(InvalidArgumentException::class, 'Credit amount must be positive.');

it('prevents negative debit amount', function () {
    $wallet = Wallet::factory()->create();

    $service = app(WalletService::class);
    $service->debit($wallet, -100, WalletTransactionType::WITHDRAWAL);
})->throws(InvalidArgumentException::class, 'Debit amount must be positive.');

it('prevents debit exceeding balance', function () {
    $wallet = Wallet::factory()->withBalance(1000)->create();

    $service = app(WalletService::class);
    $service->debit($wallet, 5000, WalletTransactionType::WITHDRAWAL);
})->throws(RuntimeException::class, 'Insufficient balance.');

it('prevents operations on frozen wallet', function () {
    $wallet = Wallet::factory()->withBalance(10000)->frozen()->create();

    $service = app(WalletService::class);
    $service->credit($wallet, 1000, WalletTransactionType::TOPUP);
})->throws(RuntimeException::class, 'Wallet is frozen. Contact support.');

it('prevents debit on frozen wallet', function () {
    $wallet = Wallet::factory()->withBalance(10000)->frozen()->create();

    $service = app(WalletService::class);
    $service->debit($wallet, 1000, WalletTransactionType::WITHDRAWAL);
})->throws(RuntimeException::class, 'Wallet is frozen. Contact support.');
