<?php

declare(strict_types=1);

namespace App\Services\Payment\Contracts;

use App\Services\Payment\Data\PaymentIntent;
use App\Services\Payment\Data\PaymentRedirect;
use App\Services\Payment\Data\PaymentVerification;
use App\Services\Payment\PaymentGatewayResolver;

/**
 * A payment gateway, reduced to the three things this application needs.
 *
 * Deliberately three methods and no more. The routing layer already existed —
 * `payment_gateways`, the `country_currency_gateway` pivot and
 * {@see PaymentGatewayResolver} — expecting a driver that
 * was never written; `PaymentService` had a `match` with one arm.
 */
interface PaymentProvider
{
    /**
     * Start a charge and return where to send the payer.
     */
    public function initialize(PaymentIntent $intent): PaymentRedirect;

    /**
     * Ask the provider, over an authenticated channel, what really happened.
     *
     * Authoritative. Status decisions are made from this and nothing else.
     */
    public function verify(string $reference): PaymentVerification;

    /**
     * Pull our own reference out of a callback body, and trust nothing else in it.
     *
     * The callback is a *ping*: it says "look at this transaction", not "this
     * transaction succeeded". Providers differ in how they name the field and in
     * whether they authenticate the call at all, so extraction is the only part
     * that varies — the decision is always made by {@see self::verify()}.
     */
    public function referenceFromCallback(array $payload): ?string;
}
