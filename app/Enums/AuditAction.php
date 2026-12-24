<?php

declare(strict_types=1);

namespace App\Enums;

enum AuditAction: string
{
    case UserSuspended = 'user.suspended';
    case UserReactivated = 'user.reactivated';
    case RoleAssigned = 'user.role_assigned';
    case RoleStripped = 'user.role_stripped';
    case AgentPublishingRevoked = 'agent.publishing_revoked';
    case AgentPublishingRestored = 'agent.publishing_restored';
    case CampaignUpdated = 'campaign.updated';
    case GrantIssued = 'grant.issued';
    case NotificationTypeUpdated = 'notification_type.updated';
    case SettingUpdated = 'setting.updated';
    case PlanFeatureUpdated = 'plan_feature.updated';

    case EmailChangeRequested = 'account.email_change_requested';
    case EmailChanged = 'account.email_changed';
    case PasswordReset = 'account.password_reset';
    case PasswordSet = 'account.password_set';

    public function label(): string
    {
        return match ($this) {
            self::UserSuspended => 'User suspended',
            self::UserReactivated => 'User reactivated',
            self::RoleAssigned => 'Role assigned',
            self::RoleStripped => 'Role stripped',
            self::CampaignUpdated => 'Campaign updated',
            self::GrantIssued => 'Grant issued',
            self::NotificationTypeUpdated => 'Notification type updated',
            self::SettingUpdated => 'Platform setting updated',
            self::PlanFeatureUpdated => 'Plan feature updated',
        };
    }
}
