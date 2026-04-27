<?php

declare(strict_types=1);

namespace App\Rules;

use App\Models\Currency;
use App\Models\CurrencyVisitFeeBound;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates that a visit fee falls within the platform-set min/max for the
 * given currency. Bounds are seeded into `currency_visit_fee_bounds` and are
 * admin-tunable without code changes.
 *
 * Use as: ['visit_fee' => ['required', 'numeric', new WithinVisitFeeBounds('XAF')]]
 *
 * Failure shape: returns `VISIT_FEE_OUT_OF_BOUNDS` so the frontend can render
 * a specific error code rather than parsing the message.
 */
class WithinVisitFeeBounds implements ValidationRule
{
    public function __construct(
        private readonly ?string $currencyIsoCode,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->currencyIsoCode === null || trim($this->currencyIsoCode) === '') {
            $fail('VISIT_FEE_OUT_OF_BOUNDS');

            return;
        }

        $currency = Currency::where('iso_code', strtoupper($this->currencyIsoCode))->first();

        if (! $currency) {
            $fail('VISIT_FEE_OUT_OF_BOUNDS');

            return;
        }

        $bounds = CurrencyVisitFeeBound::where('currency_id', $currency->id)->first();

        if (! $bounds) {
            $fail('VISIT_FEE_OUT_OF_BOUNDS');

            return;
        }

        $fee = (float) $value;

        if ($fee < (float) $bounds->min_fee || $fee > (float) $bounds->max_fee) {
            $fail('VISIT_FEE_OUT_OF_BOUNDS');
        }
    }
}
