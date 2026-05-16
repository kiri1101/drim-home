<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Plan;
use App\Models\User;
use App\Services\Subscription\GrantService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('grants:issue
    {user : User email or UUID}
    {plan : Plan slug or UUID}
    {days : Number of days the grant is valid for}
    {--reason= : Audit reason (required)}
    {--by= : Optional admin email or UUID who issued the grant}
')]
#[Description('Issue a manual promotional grant. Until Phase 12 admin UI lands, the support tool of choice.')]
class GrantsIssue extends Command
{
    public function handle(GrantService $grantService): int
    {
        $userArg = (string) $this->argument('user');
        $planArg = (string) $this->argument('plan');
        $days = (int) $this->argument('days');
        $reason = (string) ($this->option('reason') ?? '');
        $byArg = $this->option('by');

        if ($reason === '') {
            $this->error('--reason is required for audit purposes.');

            return self::FAILURE;
        }

        if ($days <= 0) {
            $this->error('Days must be a positive integer.');

            return self::FAILURE;
        }

        $user = $this->resolveUser($userArg);
        $plan = $this->resolvePlan($planArg);
        $by = $byArg !== null ? $this->resolveUser((string) $byArg) : null;

        if ($user === null) {
            $this->error("User '{$userArg}' not found.");

            return self::FAILURE;
        }

        if ($plan === null) {
            $this->error("Plan '{$planArg}' not found.");

            return self::FAILURE;
        }

        if ($byArg !== null && $by === null) {
            $this->error("Granter '{$byArg}' not found.");

            return self::FAILURE;
        }

        $grant = $grantService->issueManual($user, $plan, $days, $reason, $by);

        $this->info(sprintf(
            'Granted plan "%s" to %s for %d days (expires %s). Grant uuid: %s',
            $plan->slug,
            $user->email,
            $days,
            $grant->expires_at->toIso8601String(),
            $grant->uuid,
        ));

        return self::SUCCESS;
    }

    private function resolveUser(string $identifier): ?User
    {
        if (Str::isUuid($identifier)) {
            return User::query()->where('uuid', $identifier)->first();
        }

        return User::query()->where('email', $identifier)->first();
    }

    private function resolvePlan(string $identifier): ?Plan
    {
        if (Str::isUuid($identifier)) {
            return Plan::query()->where('uuid', $identifier)->first();
        }

        return Plan::query()->where('slug', $identifier)->first();
    }
}
