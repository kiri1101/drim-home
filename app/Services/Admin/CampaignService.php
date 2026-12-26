<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\AuditAction;
use App\Models\PromotionalCampaign;
use App\Models\User;
use App\Services\Audit\AuditService;

class CampaignService
{
    public function __construct(private AuditService $audit) {}

    public function update(PromotionalCampaign $campaign, array $attributes, User $admin): PromotionalCampaign
    {
        $changes = [];

        foreach (['is_active', 'starts_at', 'ends_at'] as $field) {
            if (array_key_exists($field, $attributes)) {
                $campaign->{$field} = $attributes[$field];
                $changes[$field] = $attributes[$field];
            }
        }

        if (array_key_exists('config', $attributes) && is_array($attributes['config'])) {
            $campaign->config = array_merge($campaign->config ?? [], $attributes['config']);
            $changes['config'] = $attributes['config'];
        }

        if ($campaign->isDirty('is_active')) {
            $campaign->disabled_at = $campaign->is_active ? null : now();
        }

        $campaign->save();

        $this->audit->record($admin, AuditAction::CampaignUpdated->value, $campaign, $changes);

        return $campaign->fresh();
    }
}
