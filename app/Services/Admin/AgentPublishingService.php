<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Enums\VisitStatus;
use App\Exceptions\Admin\AdminGuardException;
use App\Models\User;
use App\Models\Visit;
use App\Notifications\AgentPublishingRestoredNotification;
use App\Notifications\AgentPublishingRevokedNotification;
use App\Services\Audit\AuditService;
use App\Services\Listing\ListingTakedownService;
use App\Services\Media\MediaVisibilityService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class AgentPublishingService
{
    public function __construct(
        private AuditService $audit,
        private ListingTakedownService $takedown,
        private MediaVisibilityService $mediaVisibility,
    ) {}

    public function revoke(User $agent, User $admin, string $reason, bool $takeDownListings = false, array $context = []): array
    {
        $this->assertIsAgent($agent);

        $takenDown = DB::transaction(function () use ($agent, $admin, $reason, $takeDownListings, $context): array {
            User::query()->whereKey($agent->id)->sharedLock()->first();

            $agent->profile?->forceFill(['publishing_enabled_at' => null])->save();

            $uuids = $takeDownListings ? $this->takedown->returnLiveListingsToDraft($agent) : [];

            $this->audit->record($admin, AuditAction::AgentPublishingRevoked->value, $agent, [
                ...$context,
                'reason' => $reason,
                'listings_taken_down' => count($uuids),
                'listing_uuids' => $uuids,
            ]);

            if ($uuids !== []) {
                $this->mediaVisibility->syncForAgent($agent->id);
            }

            return $uuids;
        });

        $agent->notify(new AgentPublishingRevokedNotification($reason, count($takenDown)));

        $upcoming = $this->upcomingVisits($agent);

        return [
            'listings_taken_down' => $takenDown,
            'upcoming_visits' => $upcoming,
            'upcoming_visit_count' => $upcoming->count(),
        ];
    }

    public function restore(User $agent, User $admin, ?string $reason = null): User
    {
        $this->assertIsAgent($agent);

        $agent->profile?->forceFill(['publishing_enabled_at' => now()])->save();

        $this->audit->record(
            $admin,
            AuditAction::AgentPublishingRestored->value,
            $agent,
            $reason !== null ? ['reason' => $reason] : [],
        );

        $agent->notify(new AgentPublishingRestoredNotification);

        return $agent->fresh();
    }

    private function upcomingVisits(User $agent): Collection
    {
        return Visit::query()
            ->where('agent_id', $agent->id)
            ->whereIn('status', [VisitStatus::PENDING->value, VisitStatus::SCHEDULED->value])
            ->where('scheduled_at', '>=', now())
            ->with(['renter', 'marketActivity'])
            ->orderBy('scheduled_at')
            ->get();
    }

    private function assertIsAgent(User $user): void
    {
        if (! $user->hasRole(UserRole::Agent->value)) {
            throw new AdminGuardException('That account is not an agent.', 'NOT_AN_AGENT');
        }
    }
}
