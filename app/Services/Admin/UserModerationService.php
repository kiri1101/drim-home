<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\AuditAction;
use App\Enums\MarketActivityStatus;
use App\Enums\ProfileStatus;
use App\Enums\UserRole;
use App\Exceptions\Admin\AdminGuardException;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Services\Listing\CatalogueCache;
use App\Services\Media\MediaVisibilityService;
use Illuminate\Support\Facades\DB;

/**
 * Admin moderation actions on user accounts — suspension and role management.
 * Every mutation writes an audit row via {@see AuditService}. Safety
 * guards throw {@see AdminGuardException} (rendered as 422).
 */
class UserModerationService
{
    public function __construct(
        private AuditService $audit,
        private MediaVisibilityService $mediaVisibility,
        private CatalogueCache $catalogue,
    ) {}

    /**
     * Suspend an account: flag the profile, revoke all tokens for immediate
     * effect, and audit. EnsureActiveAccount blocks any re-login afterwards.
     */
    public function suspend(User $target, User $admin, ?string $reason = null): User
    {
        if ($target->id === $admin->id) {
            throw new AdminGuardException('You cannot suspend your own account.', 'CANNOT_SUSPEND_SELF');
        }

        $this->assertNotSuperAdmin($target);

        // forceFill: status is not mass-assignable (SEC-11). This service is the
        // authorized writer, so the privileged write is explicit here.
        $target->profile?->forceFill(['status' => ProfileStatus::SUSPENDED])->save();
        $target->tokens()->delete();

        $archived = $this->archiveListings($target);

        $this->audit->record(
            $admin,
            AuditAction::UserSuspended->value,
            $target,
            array_filter([
                'reason' => $reason,
                'listings_archived' => $archived ?: null,
            ], static fn ($value): bool => $value !== null),
        );

        return $target->fresh();
    }

    /**
     * The superadmin role is not grantable or revocable through the API.
     *
     * This eliminates the escalation rather than guarding it: an admin cannot
     * promote themselves or a colleague to owner, whatever they send. The only way
     * to hold the role is `php artisan superadmin:designate`, which needs shell
     * access to the server — a different kind of credential entirely.
     */
    private function assertNotSuperAdminRole(Role $role): void
    {
        if ($role->name === UserRole::SuperAdmin->value) {
            throw new AdminGuardException(
                'The superadmin role cannot be granted or revoked through the API.',
                'SUPERADMIN_NOT_ASSIGNABLE',
            );
        }
    }

    /**
     * The owner's account is not an administrable target.
     *
     * Without this, an admin could suspend the one account that oversees them —
     * which is precisely the account that must stay reachable.
     */
    private function assertNotSuperAdmin(User $target): void
    {
        if ($target->hasExactRole(UserRole::SuperAdmin->value)) {
            throw new AdminGuardException(
                'The superadmin account cannot be modified by an administrator.',
                'CANNOT_MODIFY_SUPERADMIN',
            );
        }
    }

    /**
     * Take a suspended agent's live listings off the market.
     *
     * Suspension is the terminal decision — the account cannot even sign in — so
     * leaving its listings in front of renters would mean the platform is still
     * advertising someone it has just banned. ARCHIVED rather than DRAFT for the
     * same reason: draft says "coming back", and this one is not.
     *
     * One statement rather than a loop, so an agent with several hundred listings
     * costs one round trip. Non-agents have none, and the query is a no-op for them.
     *
     * `reactivate()` deliberately does not reverse this: taking listings down is a
     * safety action and is automatic; putting them back in front of renters is a
     * decision, and belongs to the agent once their account works again.
     */
    private function archiveListings(User $target): int
    {
        $archived = DB::table('market_activities')
            ->where('user_id', $target->id)
            ->where('status', MarketActivityStatus::ACTIVE->value)
            ->whereNull('deleted_at')
            ->update([
                'status' => MarketActivityStatus::ARCHIVED->value,
                'updated_at' => now(),
            ]);

        /*
         * A bulk UPDATE fires no model events, which is why both follow-ups are
         * explicit calls rather than observers. The photos have to come down
         * with the listings (#113), or the platform is still serving the images
         * of an account it has just banned. And the catalogue cache must be
         * emptied, or the listings stay in search results until it expires
         * (Phase C1).
         */
        if ($archived > 0) {
            $this->catalogue->bump(CatalogueCache::LISTINGS);
            $this->mediaVisibility->syncForAgent($target->id);
        }

        return $archived;
    }

    /**
     * Lift a suspension. Tokens are not restored — the user logs in afresh.
     */
    public function reactivate(User $target, User $admin): User
    {
        $target->profile?->forceFill(['status' => ProfileStatus::ACTIVE])->save();

        $this->audit->record($admin, AuditAction::UserReactivated->value, $target);

        return $target->fresh();
    }

    /**
     * Grant a role. Idempotent — re-assigning a held role is a no-op.
     */
    public function assignRole(User $target, Role $role, User $admin): User
    {
        $this->assertNotSuperAdminRole($role);

        /*
         * One statement, ON CONFLICT DO NOTHING (#238). syncWithoutDetaching()
         * read the user's roles and then inserted the missing one, so a double
         * click inserted it twice and the second request died on the
         * (user_id, role_id) index. Held already is held: the re-assign this
         * method always allowed. stripRole() detaches, so no soft-deleted row
         * is left behind for this to skip over.
         */
        DB::table($target->roles()->getTable())->insertOrIgnore([
            'user_id' => $target->id,
            'role_id' => $role->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->audit->record($admin, AuditAction::RoleAssigned->value, $target, ['role' => $role->name]);

        return $target->fresh();
    }

    /**
     * Strip a role. Guards apply only to the admin role: an admin cannot
     * demote themselves, and the final administrator cannot be removed.
     */
    public function stripRole(User $target, Role $role, User $admin): User
    {
        $this->assertNotSuperAdminRole($role);
        $this->assertNotSuperAdmin($target);

        return DB::transaction(function () use ($target, $role, $admin): User {
            // hasExactRole, not hasRole: the owner satisfies `admin` through the
            // hierarchy without holding the role, and this branch is about the real
            // administrator set.
            if ($role->name === UserRole::Admin->value && $target->hasExactRole(UserRole::Admin->value)) {
                // Lock the current admin set for the duration of the transaction so
                // two admins concurrently stripping the last two administrators can't
                // both observe count > 1 and zero out every admin. (Postgres forbids
                // FOR UPDATE with aggregates, so we lock the rows then count them.)
                //
                // Last-admin check first: a sole admin removing their own admin role
                // would zero out administrators — that takes precedence over the
                // self-demotion message, which then only fires when others remain.
                $adminCount = User::query()
                    ->whereHas('roles', fn ($query) => $query->where('name', UserRole::Admin->value))
                    ->lockForUpdate()
                    ->get()
                    ->count();

                if ($adminCount <= 1) {
                    throw new AdminGuardException('Cannot remove the last administrator.', 'CANNOT_STRIP_LAST_ADMIN');
                }

                if ($target->id === $admin->id) {
                    throw new AdminGuardException('You cannot remove your own admin role.', 'CANNOT_SELF_DEMOTE');
                }
            }

            $target->roles()->detach($role->id);

            $this->audit->record($admin, AuditAction::RoleStripped->value, $target, ['role' => $role->name]);

            return $target->fresh();
        });
    }
}
