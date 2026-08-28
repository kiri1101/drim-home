<?php

declare(strict_types=1);

namespace App\Services\Payment\Data;

/**
 * Where to send the payer, and what the provider said while issuing it.
 */
class PaymentRedirect
{
    /**
     * @param  array<string, mixed>  $raw  stored verbatim on the transaction, because
     *                                     the useful field in a failed initialisation is
     *                                     always the one nobody thought to map
     */
    public function __construct(
        public readonly string $url,
        public readonly array $raw = [],
    ) {}
}
