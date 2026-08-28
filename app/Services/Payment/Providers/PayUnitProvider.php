<?php

declare(strict_types=1);

namespace App\Services\Payment\Providers;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\Payment\PaymentInitializationException;
use App\Services\Payment\Contracts\PaymentProvider;
use App\Services\Payment\Data\PaymentIntent;
use App\Services\Payment\Data\PaymentRedirect;
use App\Services\Payment\Data\PaymentVerification;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * PayUnit — https://developer.payunit.net
 *
 * Basic auth on the API user/password, plus the application token as `x-api-key`
 * and a `mode` header choosing sandbox or live. The application token differs
 * between the two modes, so a mode/token mismatch produces auth failures that
 * look exactly like bad credentials.
 */
class PayUnitProvider implements PaymentProvider
{
    public function initialize(PaymentIntent $intent): PaymentRedirect
    {
        $response = $this->request()->post($this->url('/api/gateway/initialize'), [
            // Whole units. PayUnit rejects a decimal string here, and XAF has no
            // minor unit anyway.
            'total_amount' => (int) round((float) $intent->amount),
            'currency' => $intent->currency->iso_code,
            'transaction_id' => $intent->reference,
            'return_url' => $intent->returnUrl,
            'notify_url' => $intent->notifyUrl,
            'payment_country' => $intent->country->iso_code,
        ]);

        $url = (string) $response->json('data.transaction_url', '');

        if ($response->failed() || $url === '') {
            Log::error('PayUnit initialization failed', [
                'reference' => $intent->reference,
                'status' => $response->status(),
                'response' => $response->json(),
            ]);

            throw new PaymentInitializationException;
        }

        return new PaymentRedirect($url, (array) ($response->json() ?? []));
    }

    /**
     * ⚠️ **`transaction_status` alone is not evidence of payment.**
     *
     * A transaction that has only been *initialised* — nobody has paid it, and
     * possibly nobody ever will — comes back as:
     *
     *     "transaction_status": "SUCCESS",
     *     "transaction_amount": null,
     *     "transaction_gateway": null,
     *     "message": "payment in progress"
     *
     * Observed directly against the sandbox, not inferred. Mapping that status to
     * COMPLETED would hand a paid subscription to anyone who opens a checkout page
     * and walks away.
     *
     * So a missing amount is treated as *not yet paid*, whatever the status says,
     * and {@see PaymentVerification::isSettled()} additionally requires the amount
     * to match what was charged.
     */
    public function verify(string $reference): PaymentVerification
    {
        $response = $this->request()->get($this->url('/api/gateway/paymentstatus/'.rawurlencode($reference)));
        $data = (array) $response->json('data', []);
        $raw = (array) ($response->json() ?? []);

        $amount = $data['transaction_amount'] ?? null;
        $gateway = $data['transaction_gateway'] ?? null;

        $status = match ($data['transaction_status'] ?? null) {
            // Only claim completion when the provider also reports what was taken
            // and which gateway took it. Either being null means it has not been
            // paid, regardless of the word in the status field.
            'SUCCESS' => ($amount !== null && $gateway !== null)
                ? PaymentStatus::COMPLETED
                : PaymentStatus::PENDING,
            'FAILED' => PaymentStatus::FAILED,
            'CANCELLED' => PaymentStatus::CANCELLED,
            default => PaymentStatus::PENDING,
        };

        return new PaymentVerification(
            status: $status,
            method: $this->mapMethod(is_string($gateway) ? $gateway : null),
            amount: $amount !== null ? (string) $amount : null,
            gateway: is_string($gateway) ? $gateway : null,
            raw: $raw,
        );
    }

    /**
     * PayUnit documents **no webhook signature, HMAC or verification header**.
     *
     * That is survivable only because nothing here trusts the body: the reference
     * is extracted and everything else is discarded, then {@see self::verify()}
     * asks over an authenticated channel. A forged callback therefore achieves one
     * thing — a redundant status lookup on a transaction the sender does not own.
     */
    public function referenceFromCallback(array $payload): ?string
    {
        foreach (['transaction_id', 'transactionId', 'reference'] as $key) {
            if (! empty($payload[$key]) && is_string($payload[$key])) {
                return $payload[$key];
            }
        }

        return null;
    }

    /**
     * PayUnit names the processor rather than the instrument — `CM_MTNMOMO`,
     * `CM_ORANGE`, `WORLD_VISA` — so the same substring matching the CinetPay
     * driver uses maps them onto the shared enum.
     */
    private function mapMethod(?string $value): ?PaymentMethod
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = mb_strtoupper($value);

        return match (true) {
            str_contains($value, 'MTN') => PaymentMethod::MTN_MOMO,
            str_contains($value, 'ORANGE') => PaymentMethod::ORANGE_MONEY,
            str_contains($value, 'VISA') => PaymentMethod::VISA,
            str_contains($value, 'MASTERCARD'), str_contains($value, 'MC') => PaymentMethod::MASTERCARD,
            default => null,
        };
    }

    private function request(): PendingRequest
    {
        return Http::withHeaders([
            'x-api-key' => (string) config('payment.providers.payunit.application_token'),
            'mode' => (string) config('payment.providers.payunit.mode'),
        ])
            ->withBasicAuth(
                (string) config('payment.providers.payunit.api_user'),
                (string) config('payment.providers.payunit.api_password'),
            )
            ->acceptJson()
            ->timeout((int) config('payment.timeout', 20));
    }

    private function url(string $path): string
    {
        return rtrim((string) config('payment.providers.payunit.base_url'), '/').$path;
    }
}
