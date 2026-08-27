<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Typo-safe vocabulary for the `action` slug stored on audit_logs.
 * The DB column and API contract stay plain strings (frontend maps copy);
 * this enum just keeps writer call-sites honest. Grows per sub-phase.
 */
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

    /*
     * Account-security events, actor = the account holder rather than an admin.
     * These are the rows an incident investigation actually reaches for: an email
     * change is how an account is taken over, and a password reset is how it is
     * kept. Everything above this line is something staff did; everything below
     * is something that happened to an account.
     */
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
