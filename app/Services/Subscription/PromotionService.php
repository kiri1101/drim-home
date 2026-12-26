<?php

declare(strict_types=1);

namespace App\Services\Subscription;

use App\Enums\AuditAction;
use App\Enums\CampaignType;
use App\Enums\PromotionStatus;
use App\Exceptions\BusinessRuleException;
use App\Jobs\GivePromotion;
use App\Jobs\WarnOfStoppedPromotion;
use App\Models\Plan;
use App\Models\PromotionalCampaign;
use App\Models\User;
use App\Models\UserGrant;
use App\Services\Audit\AuditService;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PromotionService
{
    public function __construct(
        private AuditService $audit,
        private PromotionGroup $group,
    ) {}

    public function create(array $input, User $admin): PromotionalCampaign
    {
        return $this->save(function () use ($input, $admin): PromotionalCampaign {
            $promotion = new PromotionalCampaign(['type' => CampaignType::PROMOTION, 'is_active' => true, 'created_by' => $admin->id]);

            return $this->fill($promotion, $input, $admin, AuditAction::PromotionCreated);
        });
    }

    public function update(PromotionalCampaign $promotion, array $input, User $admin): PromotionalCampaign
    {
        return $this->save(function () use ($promotion, $input, $admin): PromotionalCampaign {
            return $this->fill($this->lockScheduled($promotion), $input, $admin, AuditAction::PromotionUpdated);
        });
    }

    public function changeLastDay(PromotionalCampaign $promotion, string $lastDay, User $admin): PromotionalCampaign
    {
        return DB::transaction(function () use ($promotion, $lastDay, $admin): PromotionalCampaign {
            $promotion = $this->lockRunning($promotion);
            $previous = $promotion->ends_at->toImmutable()->subSecond()->setTimezone(config('subscription.timezone'))->toDateString();

            $promotion->update(['ends_at' => $this->group->endOf($lastDay)]);
            UserGrant::query()->where('campaign_id', $promotion->id)->update(['expires_at' => $promotion->ends_at]);
            $this->audit->record($admin, AuditAction::PromotionLastDayChanged->value, $promotion, ['from' => $previous, 'to' => $lastDay]);

            return $promotion;
        });
    }

    public function stop(PromotionalCampaign $promotion, User $admin): PromotionalCampaign
    {
        return DB::transaction(function () use ($promotion, $admin): PromotionalCampaign {
            $promotion = $this->lockRunning($promotion);

            $now = now();

            $agents = UserGrant::query()->where('campaign_id', $promotion->id)->update(['expires_at' => $now]);
            $promotion->forceFill(['ends_at' => $now, 'stopped_at' => $now, 'slug' => $this->retiredSlug($promotion)])->save();
            $this->audit->record($admin, AuditAction::PromotionStopped->value, $promotion, ['name' => $promotion->name, 'agents' => $agents]);
            WarnOfStoppedPromotion::dispatch($promotion)->afterCommit();

            return $promotion;
        });
    }

    public function delete(PromotionalCampaign $promotion, User $admin): void
    {
        DB::transaction(function () use ($promotion, $admin): void {
            $promotion = $this->lockScheduled($promotion);

            $promotion->update(['slug' => $this->retiredSlug($promotion)]);
            $promotion->delete();
            $this->audit->record($admin, AuditAction::PromotionDeleted->value, $promotion, ['name' => $promotion->name]);
        });
    }

    private function save(Closure $write): PromotionalCampaign
    {
        try {
            return DB::transaction($write);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => __('validation.promotion_name_taken')]);
        }
    }

    private function fill(PromotionalCampaign $promotion, array $input, User $admin, AuditAction $action): PromotionalCampaign
    {
        $plan = Plan::query()->where('uuid', $input['plan'])->firstOrFail();
        $group = $this->group->fromInput($input);

        $promotion->fill([
            'slug' => 'promotion-'.sha1(Str::lower(Str::squish($input['name'])).'|'.$input['first_day']),
            'name' => $input['name'],
            'plan_id' => $plan->id,
            'config' => $group,
            'starts_at' => $this->group->startOf($input['first_day']),
            'ends_at' => $this->group->endOf($input['last_day']),
        ])->save();

        $this->audit->record($admin, $action->value, $promotion, [
            'name' => $input['name'],
            'plan' => $plan->slug,
            'first_day' => $input['first_day'],
            'last_day' => $input['last_day'],
            'group' => $group,
        ]);

        if ($promotion->isLive()) {
            GivePromotion::dispatch($promotion)->afterCommit();
        }

        return $promotion;
    }

    private function lockScheduled(PromotionalCampaign $promotion): PromotionalCampaign
    {
        $promotion = $this->lock($promotion);

        if ($promotion->status() !== PromotionStatus::SCHEDULED) {
            throw new BusinessRuleException('This promotion has started. Only its last day can change.', 'PROMOTION_STARTED');
        }

        return $promotion;
    }

    private function lockRunning(PromotionalCampaign $promotion): PromotionalCampaign
    {
        $promotion = $this->lock($promotion);

        if ($promotion->status() !== PromotionStatus::RUNNING) {
            throw new BusinessRuleException('This promotion is not running.', 'PROMOTION_NOT_RUNNING');
        }

        return $promotion;
    }

    private function lock(PromotionalCampaign $promotion): PromotionalCampaign
    {
        return PromotionalCampaign::query()->whereKey($promotion->id)->lock('for no key update')->firstOrFail();
    }

    private function retiredSlug(PromotionalCampaign $promotion): string
    {
        return "promotion-{$promotion->uuid}";
    }
}
