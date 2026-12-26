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
    case PromotionCreated = 'promotion.created';
    case PromotionUpdated = 'promotion.updated';
    case PromotionLastDayChanged = 'promotion.last_day_changed';
    case PromotionStopped = 'promotion.stopped';
    case PromotionDeleted = 'promotion.deleted';
    case GrantIssued = 'grant.issued';
    case NotificationTypeUpdated = 'notification_type.updated';
    case SettingUpdated = 'setting.updated';
    case PlanFeatureUpdated = 'plan_feature.updated';

    case EmailChangeRequested = 'account.email_change_requested';
    case EmailChanged = 'account.email_changed';
    case PasswordReset = 'account.password_reset';
    case PasswordSet = 'account.password_set';
    case TwoFactorEnabled = 'account.two_factor_enabled';
    case TwoFactorReset = 'account.two_factor_reset';
    case TwoFactorRecoveryUsed = 'account.two_factor_recovery_used';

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
            self::TwoFactorEnabled => 'Second sign-in step turned on',
            self::TwoFactorReset => 'Second sign-in step reset',
            self::TwoFactorRecoveryUsed => 'Recovery code used',
        };
    }
}
