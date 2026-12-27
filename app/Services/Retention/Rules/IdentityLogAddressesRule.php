<?php

declare(strict_types=1);

namespace App\Services\Retention\Rules;

use App\Models\VerificationAuditLog;
use App\Services\Retention\RetentionRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class IdentityLogAddressesRule extends RetentionRule
{
    public function name(): string
    {
        return 'IP addresses in the identity log';
    }

    public function due(): Builder
    {
        return VerificationAuditLog::query()
            ->whereNotNull('ip_address')
            ->where('created_at', '<=', $this->periods->cutoff('identity_log_ips'));
    }

    public function erase(Model $record): void
    {
        $record->update(['ip_address' => null]);
    }
}
