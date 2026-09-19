<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Whether an agent's listings can reach renters, and if not, why (#133).
 *
 * `profiles.publishing_enabled_at` alone can't answer the "why": identity
 * approval sets it, while an admin revocation and an upheld report's freeze
 * (#96) both clear it back to null, the same value a brand-new agent has. The
 * identity verification is what separates "not yet" from "taken away".
 */
enum PublishingStatus: string
{
    /** Cleared to publish. */
    case ENABLED = 'enabled';

    /** Never cleared: their identity isn't approved yet. */
    case AWAITING_IDENTITY = 'awaiting_identity';

    /** Identity approved, but publishing was revoked or frozen by an admin. */
    case SUSPENDED = 'suspended';
}
