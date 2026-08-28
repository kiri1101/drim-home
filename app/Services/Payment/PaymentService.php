<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Exceptions\Payment\MissingProfileCountryException;
use App\Models\PaymentTransaction;
use App\Models\Plan;
use App\Models\User;
use App\Services\Payment\Data\PaymentIntent;
use App\Services\Payment\Data\PaymentVerification;
use App\Services\Subscription\SubscriptionService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Charges and reconciliation, provider-agnostic.
 *
 * Everything gateway-specific lives behind {@see Contracts\PaymentProvider}. What
 * stays here is the part that must be identical whoever processes the money:
 * which transaction, for how much, and what happens once it is confirmed.
 */
class PaymentService
{
    public function __construct(
        private PaymentGatewayResolver $gatewayResolver,
        private PaymentProviderFactory $providers,
        private SubscriptionService $subscriptionService,
    ) {}

    /**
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
        $provider = $this->providers->for($gateway);

        $reference = 'DH-'.Str::upper(Str::random(12));

        $payment = PaymentTransaction::create([
            'user_id' => $user->id,
            'currency_id' => $currency->id,
            'plan_id' => $plan->id,
            'gateway' => $gateway->code,
            'gateway_transaction_id' => $reference,
            'purpose' => PaymentPurpose::SUBSCRIPTION_CHARGE,
            'amount' => $plan->price,
            'status' => PaymentStatus::PENDING,
        ]);

        try {
            $redirect = $provider->initialize(new PaymentIntent(
                user: $user,
                country: $country,
                currency: $currency,
                reference: $reference,
                amount: (string) $plan->price,
                description: "Subscription: {$plan->name}",
                returnUrl: $this->resolveReturnUrl($options['return_url'] ?? null),
                notifyUrl: route('api.v1.payments.webhook'),
            ));
        } catch (\Throwable $e) {
            // The row exists either way, so a failed start is a FAILED payment
            // with the provider's own words attached rather than a gap.
            $payment->update(['status' => PaymentStatus::FAILED]);

            throw $e;
        }

        $payment->update([
            'status' => PaymentStatus::PROCESSING,
            'gateway_response' => $redirect->raw,
        ]);

        return [
            'payment_url' => $redirect->url,
            'payment_transaction_id' => $payment->uuid,
        ];
    }

    /**
     * Reconcile a transaction the provider has told us to look at.
     *
     * **The callback is a ping, not evidence.** Only the reference is taken from
     * it; the outcome comes from an authenticated `verify()`. That is what makes
     * PayUnit's complete absence of webhook signing survivable — a forged callback
     * achieves one redundant status lookup on a transaction the sender does not
     * own — and it is stricter than trusting even a signed CinetPay body, which
     * proves the sender knew a secret and nothing about the payment.
     *
     * Idempotent on the transaction: a second callback for a completed payment is
     * a no-op.
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws ConnectionException
     */
    public function handleWebhook(array $payload, ?string $gatewayCode = null): void
    {
        $provider = $gatewayCode !== null
            ? $this->providers->make($gatewayCode)
            : $this->providers->default();

        $reference = $provider->referenceFromCallback($payload);

        if ($reference === null) {
            Log::warning('Payment callback carried no transaction reference', ['payload' => $payload]);

            return;
        }

        $payment = PaymentTransaction::query()
            ->where('gateway_transaction_id', $reference)
            ->first();

        if ($payment === null) {
            Log::warning('Payment callback for an unknown transaction', ['reference' => $reference]);

            return;
        }

        if ($payment->status === PaymentStatus::COMPLETED) {
            return;
        }

        // Re-resolve from the row rather than trusting the caller: the gateway
        // that issued a transaction is the only one that can speak about it.
        $verification = $this->providers->make($payment->gateway)->verify($reference);

        $this->apply($payment, $verification);
    }

    private function apply(PaymentTransaction $payment, PaymentVerification $verification): void
    {
        DB::transaction(function () use ($payment, $verification): void {
            /** @var PaymentTransaction $locked */
            $locked = PaymentTransaction::query()->whereKey($payment->id)->lockForUpdate()->first();

            if ($locked->status === PaymentStatus::COMPLETED) {
                return;
            }

            /*
             * `isSettled` requires a matching amount, not just a status. PayUnit
             * reports `SUCCESS` on a transaction that has only been initialised —
             * observed against their sandbox — so a status comparison alone would
             * activate subscriptions nobody paid for.
             */
            if ($verification->status === PaymentStatus::COMPLETED && ! $verification->isSettled((string) $locked->amount)) {
                Log::critical('Payment reported complete but the amount does not match', [
                    'reference' => $locked->gateway_transaction_id,
                    'expected' => $locked->amount,
                    'received' => $verification->amount,
                ]);

                $locked->update([
                    'status' => PaymentStatus::FAILED,
                    'gateway_response' => $verification->raw,
                ]);

                return;
            }

            $locked->update([
                'status' => $verification->status,
                'payment_method' => $verification->method,
                'gateway_response' => $verification->raw,
            ]);

            if ($verification->status === PaymentStatus::COMPLETED
                && $locked->purpose === PaymentPurpose::SUBSCRIPTION_CHARGE) {
                $this->subscriptionService->activateFromPayment($locked->refresh());
            }
        }, attempts: 3);
    }

    /**
     * Validate the return URL against the configured frontend host. Falls back to
     * the default subscriptions page when the caller passes a foreign host —
     * defence against open-redirect through user-controlled input.
     */
    private function resolveReturnUrl(?string $url): string
    {
        $default = rtrim((string) config('app.frontend_url', ''), '/').'/subscriptions';

        if (! $url) {
            return $default;
        }

        $frontendHost = parse_url((string) config('app.frontend_url'), PHP_URL_HOST);
        $urlHost = parse_url($url, PHP_URL_HOST);

        return $urlHost === $frontendHost ? $url : $default;
    }
}
