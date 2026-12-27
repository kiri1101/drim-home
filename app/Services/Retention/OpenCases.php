<?php

declare(strict_types=1);

namespace App\Services\Retention;

use App\Enums\ReportStatus;
use App\Enums\VisitStatus;
use App\Models\MarketActivity;
use App\Models\Report;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Database\Eloquent\Builder;

class OpenCases
{
    public function leaveOut(Builder $conversations): Builder
    {
        return $conversations
            ->whereDoesntHave('visit', fn (Builder $visit): Builder => $visit->withTrashed()->where(
                fn (Builder $held): Builder => $held
                    ->where('status', VisitStatus::DISPUTED)
                    ->orWhereIn('market_activity_id', $this->reportedListings()),
            ))
            ->whereDoesntHave('marketActivity', fn (Builder $listing): Builder => $listing->withTrashed()
                ->whereIn('id', $this->heldListings()))
            ->whereDoesntHave('participants', fn (Builder $participant): Builder => $participant->withTrashed()
                ->whereIn('user_id', $this->reported(User::class)));
    }

    public function reportedListings(): Builder
    {
        return $this->reported(MarketActivity::class);
    }

    public function heldListings(): Builder
    {
        return MarketActivity::withTrashed()->select('id')->where(fn (Builder $held): Builder => $held
            ->whereIn('id', $this->reportedListings())
            ->orWhereIn('id', Visit::query()->select('market_activity_id')->where('status', VisitStatus::DISPUTED)));
    }

    private function reported(string $type): Builder
    {
        return Report::query()
            ->select('reportable_id')
            ->where('reportable_type', $type)
            ->where('status', ReportStatus::PENDING);
    }
}
