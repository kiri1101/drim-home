<?php

declare(strict_types=1);

namespace App\Services\Subscription;

use App\Enums\CampaignType;
use App\Enums\GrantSource;
use App\Models\Plan;
use App\Models\PromotionalCampaign;
use App\Models\User;
use App\Models\UserGrant;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class GrantService
{
    public function applySignupGrants(User $user): void
    {
        $campaigns = PromotionalCampaign::query()
            ->whereIn('type', [
                CampaignType::LAUNCH_PROMO->value,
                CampaignType::SIGNUP_TRIAL->value,
            ])
            ->where('is_active', true)
            ->get()
            ->filter(fn (PromotionalCampaign $campaign) => $campaign->isLive());

        foreach ($campaigns as $campaign) {
            $this->issueForCampaign($user, $campaign);
        }
    }

    public function issueForAction(User $user, string $trigger): array
    {
        $campaigns = PromotionalCampaign::query()
            ->where('type', CampaignType::ACTION_EARNED->value)
            ->where('is_active', true)
            ->get()
            ->filter(function (PromotionalCampaign $candidate) use ($trigger): bool {
                return ($candidate->config['trigger'] ?? null) === $trigger
                    && $candidate->isLive();
            });

        $grants = [];

        foreach ($campaigns as $campaign) {
            $grants[] = $this->issueForCampaign($user, $campaign);
        }

        return $grants;
    }

    public function issueReferralPair(User $inviter, User $invitee): array
    {
        if ($inviter->id === $invitee->id) {
            return [null, null];
        }

        $campaign = PromotionalCampaign::query()
            ->where('type', CampaignType::REFERRAL->value)
            ->where('is_active', true)
            ->get()
            ->first(fn (PromotionalCampaign $candidate) => $candidate->isLive());

        if ($campaign === null) {
            return [null, null];
        }

        $daysInviter = (int) ($campaign->config['days_inviter'] ?? 30);
        $daysInvitee = (int) ($campaign->config['days_invitee'] ?? 30);

        $existingInvitee = UserGrant::query()
            ->where('user_id', $invitee->id)
            ->where('source', GrantSource::REFERRAL->value)
            ->first();

        if ($existingInvitee !== null) {
            return [null, null];
        }

        $existingInviter = UserGrant::query()
            ->where('user_id', $inviter->id)
            ->where('referred_user_id', $invitee->id)
            ->where('source', GrantSource::REFERRAL->value)
            ->first();

        if ($existingInviter !== null) {
            return [null, null];
        }

        $now = Carbon::now();

        try {
            return DB::transaction(function () use ($inviter, $invitee, $campaign, $now, $daysInviter, $daysInvitee): array {
                $inviterGrant = UserGrant::create([
                    'user_id' => $inviter->id,
                    'plan_id' => $campaign->plan_id,
                    'campaign_id' => $campaign->id,
                    'source' => GrantSource::REFERRAL,
                    'granted_at' => $now,
                    'expires_at' => $now->clone()->addDays($daysInviter),
                    'referred_user_id' => $invitee->id,
                ]);

                $inviteeGrant = UserGrant::create([
                    'user_id' => $invitee->id,
                    'plan_id' => $campaign->plan_id,
                    'campaign_id' => $campaign->id,
                    'source' => GrantSource::REFERRAL,
                    'granted_at' => $now,
                    'expires_at' => $now->clone()->addDays($daysInvitee),
                    'inviter_id' => $inviter->id,
                ]);

                return [$inviterGrant, $inviteeGrant];
            });
        } catch (UniqueConstraintViolationException) {
            return [null, null];
        }
    }

    public function issueManual(User $user, Plan $plan, int $days, string $reason, ?User $grantedBy = null): UserGrant
    {
        if ($days <= 0) {
            throw new RuntimeException('Manual grant duration must be positive.');
        }

        $now = Carbon::now();

        return UserGrant::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'source' => GrantSource::MANUAL,
            'granted_at' => $now,
            'expires_at' => $now->clone()->addDays($days),
            'reason' => $reason,
            'granted_by' => $grantedBy?->id,
        ]);
    }

    private function issueForCampaign(User $user, PromotionalCampaign $campaign): UserGrant
    {
        $existing = UserGrant::query()
            ->where('user_id', $user->id)
            ->where('campaign_id', $campaign->id)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $now = Carbon::now();
        $expiresAt = $this->resolveExpiry($campaign, $now);
        $source = $this->resolveSource($campaign);

        try {
            return UserGrant::create([
                'user_id' => $user->id,
                'plan_id' => $campaign->plan_id,
                'campaign_id' => $campaign->id,
                'source' => $source,
                'granted_at' => $now,
                'expires_at' => $expiresAt,
            ]);
        } catch (UniqueConstraintViolationException) {
            return UserGrant::query()
                ->where('user_id', $user->id)
                ->where('campaign_id', $campaign->id)
                ->firstOrFail();
        }
    }

    private function resolveExpiry(PromotionalCampaign $campaign, Carbon $now): Carbon
    {
        return match ($campaign->type) {
            CampaignType::LAUNCH_PROMO => $this->launchPromoExpiry($campaign, $now),
            CampaignType::PROMOTION => $campaign->ends_at->clone(),
            CampaignType::SIGNUP_TRIAL => $now->clone()->addDays((int) ($campaign->config['days_from_signup'] ?? 30)),
            CampaignType::ACTION_EARNED => $now->clone()->addDays((int) ($campaign->config['days'] ?? 30)),
            CampaignType::REFERRAL, CampaignType::MANUAL => $now->clone()->addDays(30),
        };
    }

    private function launchPromoExpiry(PromotionalCampaign $campaign, Carbon $now): Carbon
    {
        if (($campaign->config['grant_until_campaign_end'] ?? false) && $campaign->ends_at !== null) {
            return $campaign->ends_at->clone();
        }

        $days = (int) ($campaign->config['days'] ?? 30);

        return $now->clone()->addDays($days);
    }

    private function resolveSource(PromotionalCampaign $campaign): GrantSource
    {
        return match ($campaign->type) {
            CampaignType::LAUNCH_PROMO => GrantSource::LAUNCH,
            CampaignType::SIGNUP_TRIAL => GrantSource::SIGNUP,
            CampaignType::ACTION_EARNED => GrantSource::ACTION,
            CampaignType::REFERRAL => GrantSource::REFERRAL,
            CampaignType::MANUAL => GrantSource::MANUAL,
            CampaignType::PROMOTION => GrantSource::PROMOTION,
        };
    }
}
