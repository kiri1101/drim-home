<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Enums\PaymentMethod;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Exceptions\Payment\MissingProfileCountryException;
use App\Exceptions\Payment\PaymentInitializationException;
use App\Models\Country;
use App\Models\Currency;
use App\Models\PaymentTransaction;
use App\Models\Plan;
use App\Models\User;
use App\Services\Subscription\SubscriptionService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Phase 11.5 rebuild — slim, subscription-only PaymentService.
 *
 * The pre-pivot service handled top-ups, wallet credit, visit-booking
 * settlement and escrow routing. All of that is gone: this service exists
 * solely to (a) start a CinetPay charge for a Plan and (b) reconcile the
 * webhook into an activated `user_subscriptions` row.
 */
class PaymentService
{
    private string $apiKey;

    private string $siteId;

    private string $baseUrl;

    public function __construct(
        private PaymentGatewayResolver $gatewayResolver,
        private SubscriptionService $subscriptionService,
    ) {
        $this->apiKey = (string) config('services.cinetpay.api_key', '');
        $this->siteId = (string) config('services.cinetpay.site_id', '');
        $this->baseUrl = (string) config('services.cinetpay.base_url', 'https://api-checkout.cinetpay.com/v2');
    }

    /**
     * Initialize a CinetPay charge for the given plan. Returns the redirect URL
     * the frontend should send the user to, plus our internal transaction UUID
     * for client-side reconciliation.
     *
     * @param  array{return_url?: string}  $options
     * @return array{payment_url: string, payment_transaction_id: string}
     *
     * @throws ConnectionException
     */
    public function initializeSubscriptionCharge(User $user, Plan $plan, array $options = []): array
    {
        $user->loadMissing('profile.country');
        $country = $user->profile?->country;

        if ($country === null) {
            throw new MissingProfileCountryException;
        }

        $plan->loadMissing('currency');
        $currency = $plan->currency;

        $gateway = $this->gatewayResolver->resolve($country, $currency);

        return match ($gateway->code) {
            'cinetpay' => $this->dispatchCinetPayCharge($user, $plan, $country, $currency, $options['return_url'] ?? null),
            default => throw new RuntimeException("Gateway {$gateway->code} is not yet implemented."),
        };
    }

    /**
     * Verify a transaction status with CinetPay. Internal to webhook
     * reconciliation — not part of the public service surface.
     *
     * @return array{payment_status: PaymentStatus, payment_method: ?PaymentMethod, raw_response: array<string, mixed>}
     *
     * @throws ConnectionException
     */
    private function verifyTransaction(string $transactionId): array
    {
        $response = Http::post("{$this->baseUrl}/payment/check", [
            'apikey' => $this->apiKey,
            'site_id' => $this->siteId,
            'transaction_id' => $transactionId,
        ]);

        $data = $response->json('data', []);
        $rawResponse = $response->json() ?? [];

        $paymentStatus = match ($data['status'] ?? null) {
            'ACCEPTED' => PaymentStatus::COMPLETED,
            'REFUSED' => PaymentStatus::FAILED,
            'CANCELLED' => PaymentStatus::CANCELLED,
            default => PaymentStatus::PENDING,
        };

        return [
            'payment_status' => $paymentStatus,
            'payment_method' => $this->mapPaymentMethod($data['payment_method'] ?? null),
            'raw_response' => $rawResponse,
        ];
    }

    /**
     * Handle a CinetPay webhook payload. Idempotent on `gateway_transaction_id`:
     * a second webhook for an already-completed transaction is a no-op.
     *
     * @param  array{cpm_trans_id?: string}  $payload
     *
     * @throws ConnectionException
     */
    public function handleWebhook(array $payload): void
    {
        $transactionId = $payload['cpm_trans_id'] ?? null;

        if (! $transactionId) {
            Log::warning('CinetPay webhook missing transaction ID', $payload);

            return;
        }

        $payment = PaymentTransaction::query()
            ->where('gateway_transaction_id', $transactionId)
            ->first();

        if (! $payment) {
            Log::warning('CinetPay webhook: payment not found', ['transaction_id' => $transactionId]);

            return;
        }

        if ($payment->status === PaymentStatus::COMPLETED) {
            return;
        }

        $verification = $this->verifyTransaction($transactionId);

        DB::transaction(function () use ($payment, $verification, $transactionId): void {
            /** @var PaymentTransaction $locked */
            $locked = PaymentTransaction::query()->whereKey($payment->id)->lockForUpdate()->first();

            if ($locked->status === PaymentStatus::COMPLETED) {
                return;
            }

            if ($verification['payment_status'] === PaymentStatus::COMPLETED) {
                $gatewayAmount = $verification['raw_response']['data']['amount'] ?? null;

                if ($gatewayAmount !== null && bccomp((string) $locked->amount, (string) $gatewayAmount, 2) !== 0) {
                    Log::critical('CinetPay webhook: amount mismatch', [
                        'transaction_id' => $transactionId,
                        'expected' => $locked->amount,
                        'received' => $gatewayAmount,
                    ]);

                    $locked->update([
                        'status' => PaymentStatus::FAILED,
                        'gateway_response' => $verification['raw_response'],
                    ]);

                    return;
                }

                $locked->update([
                    'status' => PaymentStatus::COMPLETED,
                    'payment_method' => $verification['payment_method'],
                    'gateway_response' => $verification['raw_response'],
                ]);

                if ($locked->purpose === PaymentPurpose::SUBSCRIPTION_CHARGE) {
                    $this->subscriptionService->activateFromPayment($locked->refresh());
                }

                return;
            }

            $locked->update([
                'status' => $verification['payment_status'],
                'payment_method' => $verification['payment_method'],
                'gateway_response' => $verification['raw_response'],
            ]);
        }, attempts: 3);
    }

    /**
     * @return array{payment_url: string, payment_transaction_id: string}
     *
     * @throws ConnectionException
     */
    private function dispatchCinetPayCharge(
        User $user,
        Plan $plan,
        Country $country,
        Currency $currency,
        ?string $returnUrl,
    ): array {
        $transactionId = 'DH-'.Str::upper(Str::random(12));

        $payment = PaymentTransaction::create([
            'user_id' => $user->id,
            'currency_id' => $currency->id,
            'plan_id' => $plan->id,
            'gateway' => 'cinetpay',
            'gateway_transaction_id' => $transactionId,
            'purpose' => PaymentPurpose::SUBSCRIPTION_CHARGE,
            'amount' => $plan->price,
            'status' => PaymentStatus::PENDING,
        ]);

        $response = Http::post("{$this->baseUrl}/payment", [
            'apikey' => $this->apiKey,
            'site_id' => $this->siteId,
            'transaction_id' => $transactionId,
            'amount' => (int) (float) $plan->price,
            'currency' => $currency->iso_code,
            'description' => "Subscription: {$plan->name}",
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

            Log::error('CinetPay subscription charge initialization failed', [
                'transaction_id' => $transactionId,
                'plan_id' => $plan->id,
                'response' => $response->json(),
            ]);

            throw new PaymentInitializationException;
        }

        $payment->update([
            'status' => PaymentStatus::PROCESSING,
            'gateway_response' => $response->json(),
        ]);

        return [
            'payment_url' => (string) $response->json('data.payment_url'),
            'payment_transaction_id' => $payment->uuid,
        ];
    }

    /**
     * Validate the return URL against the configured frontend host. Falls back
     * to the default subscriptions page when the caller passes a foreign host
     * — defense against open-redirect through user-controlled input.
     */
    private function resolveReturnUrl(?string $url): string
    {
        $default = rtrim((string) config('app.frontend_url', ''), '/').'/subscriptions';

        if (! $url) {
            return $default;
        }

        $frontendHost = parse_url((string) config('app.frontend_url'), PHP_URL_HOST);
        $urlHost = parse_url($url, PHP_URL_HOST);

        if ($urlHost !== $frontendHost) {
            return $default;
        }

        return $url;
    }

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
