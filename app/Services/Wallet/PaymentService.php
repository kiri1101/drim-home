<?php

declare(strict_types=1);

namespace App\Services\Wallet;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\WalletTransactionType;
use App\Models\Country;
use App\Models\Currency;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\Visit;
use App\Services\Payment\PaymentGatewayResolver;
use App\Services\Visit\BookingPaymentService;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

class PaymentService
{
    private string $apiKey;

    private string $siteId;

    private string $secretKey;

    private string $baseUrl;

    public function __construct(
        private WalletService $walletService,
        private PaymentGatewayResolver $gatewayResolver,
        private Container $container,
    ) {
        $this->apiKey = config('services.cinetpay.api_key', '');
        $this->siteId = config('services.cinetpay.site_id', '');
        $this->secretKey = config('services.cinetpay.secret_key', '');
        $this->baseUrl = config('services.cinetpay.base_url', 'https://api-checkout.cinetpay.com/v2');
    }

    /**
     * Initialize a top-up payment via the gateway resolved for the user's
     * country and the requested currency.
     *
     * @param  array{amount: float, return_url?: string, payment_method?: string, idempotency_key?: string}  $data
     * @return array{payment_url: string, payment_transaction_id: string}
     *
     * @throws ConnectionException
     */
    public function initializeTopUp(User $user, Currency $currency, array $data): array
    {
        // Idempotency: return existing payment if same key used
        if (! empty($data['idempotency_key'])) {
            $existing = PaymentTransaction::where('user_id', $user->id)
                ->where('idempotency_key', $data['idempotency_key'])
                ->first();

            if ($existing) {
                return [
                    'payment_url' => $existing->gateway_response['data']['payment_url'] ?? null,
                    'payment_transaction_id' => $existing->uuid,
                ];
            }
        }

        $user->loadMissing('profile.country');
        $country = $user->profile?->country;

        if (! $country) {
            throw new RuntimeException('User profile is missing a country — cannot initialize payment.');
        }

        $gateway = $this->gatewayResolver->resolve($country, $currency);

        // Only CinetPay is wired today. Future gateways slot in via this match.
        return match ($gateway->code) {
            'cinetpay' => $this->initializeCinetPayTopUp($user, $country, $currency, $data),
            default => throw new RuntimeException("Gateway {$gateway->code} is not yet implemented."),
        };
    }

    /**
     * @param  array{amount: float, return_url?: string, payment_method?: string, idempotency_key?: string}  $data
     * @return array{payment_url: string, payment_transaction_id: string}
     *
     * @throws ConnectionException
     */
    private function initializeCinetPayTopUp(
        User $user,
        Country $country,
        Currency $currency,
        array $data,
    ): array {
        $wallet = $this->walletService->getOrCreateWallet($user, $currency);
        $transactionId = 'DH-'.Str::upper(Str::random(12));

        $payment = PaymentTransaction::create([
            'user_id' => $user->id,
            'wallet_id' => $wallet->id,
            'currency_id' => $currency->id,
            'gateway' => 'cinetpay',
            'gateway_transaction_id' => $transactionId,
            'purpose' => PaymentTransaction::PURPOSE_TOPUP,
            'amount' => $data['amount'],
            'payment_method' => isset($data['payment_method']) ? PaymentMethod::tryFrom($data['payment_method']) : null,
            'status' => PaymentStatus::PENDING,
            'idempotency_key' => $data['idempotency_key'] ?? null,
        ]);

        return $this->dispatchCinetPayPayment(
            $payment,
            $user,
            $country,
            $currency,
            (int) $data['amount'],
            'Wallet top-up',
            $data['return_url'] ?? null,
        );
    }

    /**
     * Initialize a CinetPay payment dedicated to funding a visit booking.
     *
     * The PaymentTransaction is created with `purpose=visit_booking` and
     * `visit_id` set so the webhook handler can find the corresponding
     * AWAITING_PAYMENT visit and call BookingPaymentService::settle().
     *
     * @return array{payment_url: string, payment_transaction_id: string}
     *
     * @throws ConnectionException
     */
    public function initializeVisitBookingPayment(
        User $renter,
        Visit $visit,
        ?string $returnUrl = null,
    ): array {
        $visit->loadMissing('currency');
        $currency = $visit->currency;

        $renter->loadMissing('profile.country');
        $country = $renter->profile?->country;

        if (! $country) {
            throw new RuntimeException('Renter profile is missing a country — cannot initialize booking payment.');
        }

        $gateway = $this->gatewayResolver->resolve($country, $currency);

        if ($gateway->code !== 'cinetpay') {
            throw new RuntimeException("Gateway {$gateway->code} is not yet implemented for booking payments.");
        }

        $wallet = $this->walletService->getOrCreateWallet($renter, $currency);
        $transactionId = 'DH-'.Str::upper(Str::random(12));

        $payment = PaymentTransaction::create([
            'user_id' => $renter->id,
            'wallet_id' => $wallet->id,
            'currency_id' => $currency->id,
            'visit_id' => $visit->id,
            'gateway' => 'cinetpay',
            'gateway_transaction_id' => $transactionId,
            'purpose' => PaymentTransaction::PURPOSE_VISIT_BOOKING,
            'amount' => $visit->visit_fee,
            'status' => PaymentStatus::PENDING,
        ]);

        return $this->dispatchCinetPayPayment(
            $payment,
            $renter,
            $country,
            $currency,
            (int) (float) $visit->visit_fee,
            "Visit booking #{$visit->uuid}",
            $returnUrl,
        );
    }

    /**
     * Send the actual CinetPay /payment request for an existing
     * PaymentTransaction row and update it with the response. Shared between
     * the top-up and visit-booking flows.
     *
     * @return array{payment_url: string, payment_transaction_id: string}
     *
     * @throws ConnectionException
     */
    private function dispatchCinetPayPayment(
        PaymentTransaction $payment,
        User $user,
        Country $country,
        Currency $currency,
        int $amount,
        string $description,
        ?string $returnUrl,
    ): array {
        $response = Http::post("{$this->baseUrl}/payment", [
            'apikey' => $this->apiKey,
            'site_id' => $this->siteId,
            'transaction_id' => $payment->gateway_transaction_id,
            'amount' => $amount,
            'currency' => $currency->iso_code,
            'description' => $description,
            'return_url' => $this->resolveReturnUrl($returnUrl),
            'notify_url' => route('api.v1.payments.webhook'),
            'channels' => 'ALL',
            'customer_name' => $user->last_name,
            'customer_surname' => $user->first_name,
            'customer_email' => $user->email,
            'customer_phone_number' => $user->phone ?? '',
            'customer_address' => '',
            'customer_city' => '',
            'customer_country' => $country->iso_code,
        ]);

        if ($response->failed() || $response->json('code') !== '201') {
            $payment->update([
                'status' => PaymentStatus::FAILED,
                'gateway_response' => $response->json(),
            ]);

            Log::error('CinetPay payment initialization failed', [
                'transaction_id' => $payment->gateway_transaction_id,
                'purpose' => $payment->purpose,
                'response' => $response->json(),
            ]);

            throw new RuntimeException('Payment initialization failed. Please try again.');
        }

        $payment->update([
            'status' => PaymentStatus::PROCESSING,
            'gateway_response' => $response->json(),
        ]);

        return [
            'payment_url' => $response->json('data.payment_url'),
            'payment_transaction_id' => $payment->uuid,
        ];
    }

    /**
     * Handle CinetPay webhook notification.
     *
     * @param  array{cpm_trans_id: string}  $payload
     */
    public function handleWebhook(array $payload): void
    {
        $transactionId = $payload['cpm_trans_id'] ?? null;

        if (! $transactionId) {
            Log::warning('CinetPay webhook missing transaction ID', $payload);

            return;
        }

        $payment = PaymentTransaction::where('gateway_transaction_id', $transactionId)->first();

        if (! $payment) {
            Log::warning('CinetPay webhook: payment not found', ['transaction_id' => $transactionId]);

            return;
        }

        if ($payment->status === PaymentStatus::COMPLETED) {
            return;
        }

        $status = $this->verifyTransaction($transactionId);

        DB::transaction(function () use ($payment, $status, $transactionId): void {
            /** @var PaymentTransaction $locked */
            $locked = PaymentTransaction::whereKey($payment->id)->lockForUpdate()->first();

            // Re-check inside the lock — prevents concurrent webhooks double-crediting
            if ($locked->status === PaymentStatus::COMPLETED) {
                return;
            }

            if ($status['payment_status'] === PaymentStatus::COMPLETED) {
                $gatewayAmount = $status['raw_response']['data']['amount'] ?? null;

                if ($gatewayAmount !== null && bccomp((string) $locked->amount, (string) $gatewayAmount, 2) !== 0) {
                    Log::critical('CinetPay webhook: amount mismatch', [
                        'transaction_id' => $transactionId,
                        'expected' => $locked->amount,
                        'received' => $gatewayAmount,
                    ]);
                    $locked->update([
                        'status' => PaymentStatus::FAILED,
                        'gateway_response' => $status['raw_response'],
                    ]);

                    return;
                }

                $this->walletService->credit(
                    wallet: $locked->wallet,
                    amount: (float) $locked->amount,
                    type: WalletTransactionType::TOPUP,
                    description: 'Top-up via '.($status['payment_method']?->label() ?? 'CinetPay'),
                    reference: $locked,
                );

                // For visit-booking-purpose payments, immediately route the
                // freshly-credited amount into escrow so the wallet doesn't
                // hold the funds idle. Resolved lazily to break the
                // PaymentService <-> BookingPaymentService dependency cycle.
                if ($locked->purpose === PaymentTransaction::PURPOSE_VISIT_BOOKING) {
                    $this->container->make(BookingPaymentService::class)->settle($locked);
                }
            }

            $locked->update([
                'status' => $status['payment_status'],
                'payment_method' => $status['payment_method'],
                'gateway_response' => $status['raw_response'],
            ]);
        }, attempts: 3);
    }

    /**
     * Verify a transaction status with CinetPay.
     *
     * @return array{payment_status: PaymentStatus, payment_method: ?PaymentMethod, raw_response: array<string, mixed>}
     *
     * @throws ConnectionException
     */
    public function verifyTransaction(string $transactionId): array
    {
        $response = Http::post("{$this->baseUrl}/payment/check", [
            'apikey' => $this->apiKey,
            'site_id' => $this->siteId,
            'transaction_id' => $transactionId,
        ]);

        $data = $response->json('data', []);
        $rawResponse = $response->json();

        $paymentStatus = match ($data['status'] ?? null) {
            'ACCEPTED' => PaymentStatus::COMPLETED,
            'REFUSED' => PaymentStatus::FAILED,
            'CANCELLED' => PaymentStatus::CANCELLED,
            default => PaymentStatus::PENDING,
        };

        $paymentMethod = $this->mapPaymentMethod($data['payment_method'] ?? null);

        return [
            'payment_status' => $paymentStatus,
            'payment_method' => $paymentMethod,
            'raw_response' => $rawResponse,
        ];
    }

    /**
     * Resolve and validate the return URL against the allowed frontend domain.
     */
    private function resolveReturnUrl(?string $url): string
    {
        $default = config('app.frontend_url').'/wallet';

        if (! $url) {
            return $default;
        }

        $frontendHost = parse_url(config('app.frontend_url'), PHP_URL_HOST);
        $urlHost = parse_url($url, PHP_URL_HOST);

        if ($urlHost !== $frontendHost) {
            return $default;
        }

        return $url;
    }

    /**
     * Map CinetPay payment method strings to our enum.
     */
    private function mapPaymentMethod(?string $method): ?PaymentMethod
    {
        if (! $method) {
            return null;
        }

        $method = Str::upper($method);

        return match (true) {
            str_contains($method, 'MTN') => PaymentMethod::MTN_MOMO,
            str_contains($method, 'ORANGE') => PaymentMethod::ORANGE_MONEY,
            str_contains($method, 'VISA') => PaymentMethod::VISA,
            str_contains($method, 'MASTERCARD'), str_contains($method, 'MC') => PaymentMethod::MASTERCARD,
            default => null,
        };
    }
}
