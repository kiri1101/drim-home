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
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * CinetPay, moved behind the provider contract unchanged.
 *
 * The behaviour is exactly what `PaymentService` did before — same endpoints,
 * same status mapping, same `code === '201'` success test. Only its shape moved,
 * so a provider swap is configuration rather than a rewrite.
 */
class CinetPayProvider implements PaymentProvider
{
    public function initialize(PaymentIntent $intent): PaymentRedirect
    {
        $user = $intent->user;

        $response = Http::timeout((int) config('payment.timeout', 20))
            ->post($this->url('/payment'), [
                'apikey' => $this->config('api_key'),
                'site_id' => $this->config('site_id'),
                'transaction_id' => $intent->reference,
                'amount' => (int) (float) $intent->amount,
                'currency' => $intent->currency->iso_code,
                'description' => $intent->description,
                'return_url' => $intent->returnUrl,
                'notify_url' => $intent->notifyUrl,
                'channels' => 'ALL',
                'customer_name' => $user->last_name,
                'customer_surname' => $user->first_name,
                'customer_email' => $user->email,
                'customer_phone_number' => $user->phone ?? '',
                'customer_address' => '',
                'customer_city' => '',
                'customer_country' => $intent->country->iso_code,
            ]);

        if ($response->failed() || $response->json('code') !== '201') {
            Log::error('CinetPay initialization failed', [
                'reference' => $intent->reference,
                'response' => $response->json(),
            ]);

            throw new PaymentInitializationException;
        }

        return new PaymentRedirect(
            (string) $response->json('data.payment_url'),
            (array) ($response->json() ?? []),
        );
    }

    public function verify(string $reference): PaymentVerification
    {
        $response = Http::timeout((int) config('payment.timeout', 20))
            ->post($this->url('/payment/check'), [
                'apikey' => $this->config('api_key'),
                'site_id' => $this->config('site_id'),
                'transaction_id' => $reference,
            ]);

        $data = (array) $response->json('data', []);
        $raw = (array) ($response->json() ?? []);

        $status = match ($data['status'] ?? null) {
            'ACCEPTED' => PaymentStatus::COMPLETED,
            'REFUSED' => PaymentStatus::FAILED,
            'CANCELLED' => PaymentStatus::CANCELLED,
            default => PaymentStatus::PENDING,
        };

        return new PaymentVerification(
            status: $status,
            method: $this->mapMethod($data['payment_method'] ?? null),
            amount: isset($data['amount']) ? (string) $data['amount'] : null,
            gateway: 'cinetpay',
            raw: $raw,
        );
    }

    /**
     * CinetPay signs its callbacks, and that signature is still verified at the
     * controller before this is reached. The reference is nonetheless all that is
     * taken from the body: a valid signature proves the sender knew the secret,
     * not that the transaction succeeded.
     */
    public function referenceFromCallback(array $payload): ?string
    {
        $reference = $payload['cpm_trans_id'] ?? null;

        return is_string($reference) && $reference !== '' ? $reference : null;
    }

    /**
     * Carried over verbatim from the pre-refactor PaymentService, substring
     * matching and all: the provider returns free-form labels like "MTN Mobile
     * Money" or "VISA", and an exact-match table would silently start returning
     * null the first time one is reworded.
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

    private function config(string $key): string
    {
        return (string) config("payment.providers.cinetpay.{$key}");
    }

    private function url(string $path): string
    {
        return rtrim($this->config('base_url'), '/').$path;
    }
}
