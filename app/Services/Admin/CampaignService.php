<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\AuditAction;
use App\Models\PromotionalCampaign;
use App\Models\User;
use App\Services\Audit\AuditService;

/**
 * Edit-only management of the seeded promotional campaigns. Type, plan, and
 * slug are immutable here — those define the campaign's grant contract and are
 * only introduced via seeders/migrations. Admins flip activation, schedule the
 * window, and tune the duration config (a merge-patch; GrantService falls back
 * to sane defaults for any key, so a partial config can never break a campaign).
 */
class CampaignService
{
    public function __construct(private AuditService $audit) {}

    /**
     * @param  array<string, mixed>  $attributes  validated subset of is_active/starts_at/ends_at/config
     */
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

        $campaign->save();

        $this->audit->record($admin, AuditAction::CampaignUpdated->value, $campaign, $changes);

        return $campaign->fresh();
    }
}
