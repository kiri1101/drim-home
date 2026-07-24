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

/**
 * Issues promotional grants per the four launch mechanisms (launch_promo,
 * signup_trial, action_earned, referral) plus manual admin grants. All
 * mechanisms go through this service so idempotency and audit semantics
 * live in one place.
 */
class GrantService
{
    /**
     * Apply every launch_promo and signup_trial campaign currently live.
     * Called from the registration flow.
     */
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

    /**
     * Issue grants for every action_earned campaign matching the given trigger
     * (one per audience). Idempotent per (user, campaign) so re-firing the
     * same trigger does not stack grants.
     *
     * @return array<int, UserGrant>
     */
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

    /**
     * Issue both halves of a referral pair (inviter's reward + invitee's reward).
     * Returns [inviterGrant, inviteeGrant] when newly issued, [null, null] when
     * the pair has already been issued (idempotent) or no live referral
     * campaign exists.
     *
     * @return array{0: ?UserGrant, 1: ?UserGrant}
     */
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

        // Invitee can only redeem one referral code in their lifetime.
        $existingInvitee = UserGrant::query()
            ->where('user_id', $invitee->id)
            ->where('source', GrantSource::REFERRAL->value)
            ->first();

        if ($existingInvitee !== null) {
            return [null, null];
        }

        // Each (inviter, invitee) pair earns the inviter exactly one reward.
        $existingInviter = UserGrant::query()
            ->where('user_id', $inviter->id)
            ->where('referred_user_id', $invitee->id)
            ->where('source', GrantSource::REFERRAL->value)
            ->first();

        if ($existingInviter !== null) {
            return [null, null];
        }

        $now = Carbon::now();

        // The existence checks above are the fast path; the referral partial
        // unique indexes are the race backstop. If a concurrent delivery of the
        // same pair beat us here, one of the inserts violates its index — roll
        // back both halves and report the pair as already issued.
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

    /**
     * Issue an arbitrary admin/support grant. The reason is mandatory so the
     * audit trail explains why a free upgrade was given.
     */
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

    /**
     * Idempotently issue (or return) a grant for the given campaign. Returns
     * the existing grant when one already exists for (user, campaign). Internal
     * helper — callers go through the public issue* methods above.
     */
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

        // The existence check above is the fast path; the (user_id, campaign_id)
        // partial unique index is the race backstop. A concurrent delivery of the
        // same trigger loses the insert and returns the winning row.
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
        };
    }
}
