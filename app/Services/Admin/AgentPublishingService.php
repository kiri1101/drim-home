<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\AuditAction;
use App\Enums\MarketActivityStatus;
use App\Enums\UserRole;
use App\Enums\VisitStatus;
use App\Exceptions\Admin\AdminGuardException;
use App\Models\User;
use App\Models\Visit;
use App\Notifications\AgentPublishingRestoredNotification;
use App\Notifications\AgentPublishingRevokedNotification;
use App\Services\Audit\AuditService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Admin control over an agent's ability to put listings in front of renters.
 *
 * Separate from identity verification on purpose. Verification is a point-in-time
 * judgement about who someone is; publishing rights are an ongoing judgement about
 * whether they should be trading. Conflating them would mean an admin could only
 * stop a suspected scammer by pretending their ID was invalid, and could not stop
 * a legitimately verified agent at all.
 */
class AgentPublishingService
{
    public function __construct(private AuditService $audit) {}

    /**
     * Withdraw publishing rights.
     *
     * Live listings are **left visible by default**. Most investigations end in
     * nothing, and pulling an innocent agent's listings costs them visibility that
     * cannot be given back — the renters who searched that week are gone. The
     * take-down is opt-in for the case where leaving them up is what causes harm:
     * a report alleging the listings themselves are fraudulent.
     *
     * @param  array<string, mixed>  $context  extra audit metadata identifying what
     *                                         prompted the revocation — e.g. the uuid of
     *                                         the upheld report behind it (#96), so the
     *                                         freeze and its cause are recoverable from
     *                                         either end of the trail
     * @return array{listings_taken_down: list<string>, upcoming_visits: Collection<int, Visit>, upcoming_visit_count: int}
     */
    public function revoke(User $agent, User $admin, string $reason, bool $takeDownListings = false, array $context = []): array
    {
        $this->assertIsAgent($agent);

        $takenDown = DB::transaction(function () use ($agent, $admin, $reason, $takeDownListings, $context): array {
            // forceFill: publishing_enabled_at gates a capability, so it is not
            // mass-assignable (SEC-11) and this service is its authorised writer.
            $agent->profile?->forceFill(['publishing_enabled_at' => null])->save();

            $uuids = $takeDownListings ? $this->returnLiveListingsToDraft($agent) : [];

            $this->audit->record($admin, AuditAction::AgentPublishingRevoked->value, $agent, [
                ...$context,
                'reason' => $reason,
                'listings_taken_down' => count($uuids),
                // The ids, not just the count: "which listings did we pull" is the
                // question this record exists to answer months later.
                'listing_uuids' => $uuids,
            ]);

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

    /**
     * Give publishing rights back.
     *
     * Deliberately does **not** republish anything that was taken down. Pulling
     * listings is a safety action and happens automatically; putting them back in
     * front of renters is a decision, and it belongs to the agent — restoring a
     * wrongly-suspected account should not silently push live a few hundred
     * listings nobody has re-read.
     */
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
    private function returnLiveListingsToDraft(User $agent): array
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

        return array_map(static fn (object $row): string => $row->uuid, $rows);
    }

    /**
     * Visits this agent still has coming up.
     *
     * Surfaced rather than cancelled. Cancelling runs through the trust-score
     * machinery, so a platform-initiated sweep would penalise renters for something
     * the platform did — firing reputation side effects at innocent parties to
     * solve an admin problem is worse than the problem. An admin pulling suspected
     * fraud should still not have to go looking to discover that three renters are
     * due to meet this agent this week.
     *
     * @return Collection<int, Visit>
     */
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
