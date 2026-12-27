<?php

declare(strict_types=1);

namespace App\Services\Retention\Rules;

use App\Models\PaymentTransaction;
use App\Services\Retention\RetentionRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class PaymentsRule extends RetentionRule
{
    public function name(): string
    {
        return 'payments';
    }

    public function due(): Builder
    {
        return PaymentTransaction::query()->where('created_at', '<=', $this->periods->cutoff('payments'));
    }

    public function erase(Model $record): void
    {
        $record->delete();
    }
}
