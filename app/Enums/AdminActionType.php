<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Typo-safe vocabulary for the `action` slug stored on admin_audit_logs.
 * The DB column and API contract stay plain strings (frontend maps copy);
 * this enum just keeps writer call-sites honest. Grows per sub-phase.
 */
enum AdminActionType: string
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
        };
    }
}
