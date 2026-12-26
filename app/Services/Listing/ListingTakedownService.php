<?php

declare(strict_types=1);

namespace App\Services\Listing;

use App\Enums\MarketActivityStatus;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ListingTakedownService
{
    public function __construct(
        private CatalogueCache $catalogue,
        private LiveListingRanking $ranking,
    ) {}

    public function returnLiveListingsToDraft(User $agent): array
    {
        Property::lockAllOwnedBy($agent->id);

        return $this->returnToDraftExcept($agent, []);
    }

    public function returnExtraListingsToDraft(User $agent, int $limit): array
    {
        User::query()->whereKey($agent->id)->lockForUpdate()->first();
        Property::lockAllOwnedBy($agent->id);

        return $this->returnToDraftExcept($agent, $this->ranking->bestFirst($agent)->limit($limit)->get()->modelKeys());
    }

    private function returnToDraftExcept(User $agent, array $keptIds): array
    {
        $rows = DB::select(
            'UPDATE market_activities
                SET status = ?, updated_at = ?
              WHERE user_id = ?
                AND status = ?
                AND deleted_at IS NULL
                AND id <> ALL (?::bigint[])
          RETURNING uuid',
            [
                MarketActivityStatus::DRAFT->value,
                now(),
                $agent->id,
                MarketActivityStatus::ACTIVE->value,
                '{'.implode(',', $keptIds).'}',
            ],
        );

        $uuids = array_map(static fn (object $row): string => $row->uuid, $rows);

        if ($uuids !== []) {
            $this->catalogue->bump(CatalogueCache::LISTINGS);
        }

        return $uuids;
    }
}
