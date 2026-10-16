<?php

declare(strict_types=1);

namespace App\Services\Listing;

use App\Enums\MarketActivityStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Pulling an agent's live listings off the market.
 *
 * Its own class rather than a method on `ListingService` or `ListingQuotaService`
 * because both of those would create a cycle: `ListingService` already injects
 * `ListingQuotaService`, and the quota sweep needs the take-down. Two callers with
 * unrelated motives — an admin revoking publishing rights, and the nightly quota
 * sweep — share one operation, so it sits beneath both.
 */
class ListingTakedownService
{
    public function __construct(private CatalogueCache $catalogue) {}

    /**
     * Move every live listing back to draft, returning the uuids affected.
     *
     * One statement with RETURNING rather than SELECT-then-UPDATE: the two-step
     * version leaves a window in which a listing is published between the read and
     * the write, and the audit record would then be wrong about what it took down.
     * It is also a single round trip regardless of how many listings an agent has —
     * the loop-and-save alternative would be one query per listing.
     *
     * DRAFT rather than ARCHIVED: draft already means "not visible, still owned,
     * publishable again", so the reversal needs no new mechanism and ARCHIVED stays
     * reserved for the terminal ban path.
     *
     * @return list<string>
     */
    public function returnLiveListingsToDraft(User $agent): array
    {
        $rows = DB::select(
            'UPDATE market_activities
                SET status = ?, updated_at = ?
              WHERE user_id = ?
                AND status = ?
                AND deleted_at IS NULL
          RETURNING uuid',
            [
                MarketActivityStatus::DRAFT->value,
                now(),
                $agent->id,
                MarketActivityStatus::ACTIVE->value,
            ],
        );

        $uuids = array_map(static fn (object $row): string => $row->uuid, $rows);

        // A raw UPDATE fires no model events: empty the catalogue cache by hand (Phase C1).
        if ($uuids !== []) {
            $this->catalogue->bump(CatalogueCache::LISTINGS);
        }

        return $uuids;
    }
}
