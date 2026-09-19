<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Plan features that code actually enforces. Each case names a `features.slug`.
 *
 * Seeding a feature doesn't make it real: until #130, fifteen of the sixteen
 * seeded features gated nothing, and pricing would have sold them anyway. A
 * slug belongs here if and only if some code path reads it to allow or refuse
 * something. Only these reach public surfaces such as `GET /plans`.
 *
 * **Implementing a feature?** Add its case here in the same change as the code
 * that enforces it. That is what puts it on the pricing page.
 */
enum EnforcedFeature: string
{
    /** Live listings an agent may have at once; `-1` is unlimited. Read by ListingQuotaService. */
    case MAX_ACTIVE_LISTINGS = 'max_active_listings';

    /**
     * @return list<string>
     */
    public static function slugs(): array
    {
        return array_map(fn (self $feature): string => $feature->value, self::cases());
    }
}
