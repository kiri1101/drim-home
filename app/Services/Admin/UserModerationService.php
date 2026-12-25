<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\AuditAction;
use App\Enums\MarketActivityStatus;
use App\Enums\ProfileStatus;
use App\Enums\UserRole;
use App\Exceptions\Admin\AdminGuardException;
use App\Models\Property;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Services\Listing\CatalogueCache;
use App\Services\Media\MediaVisibilityService;
use Illuminate\Support\Facades\DB;

class UserModerationService
{
    public function __construct(
        private AuditService $audit,
        private MediaVisibilityService $mediaVisibility,
        private CatalogueCache $catalogue,
    ) {}

    public function suspend(User $target, User $admin, ?string $reason = null): User
    {
        if ($target->id === $admin->id) {
            throw new AdminGuardException('You cannot suspend your own account.', 'CANNOT_SUSPEND_SELF');
        }

        $this->assertNotSuperAdmin($target);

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

    private function assertNotSuperAdminRole(Role $role): void
    {
        if ($role->name === UserRole::SuperAdmin->value) {
            throw new AdminGuardException(
                'The superadmin role cannot be granted or revoked through the API.',
                'SUPERADMIN_NOT_ASSIGNABLE',
            );
        }
    }

    private function assertNotSuperAdmin(User $target): void
    {
        if ($target->hasExactRole(UserRole::SuperAdmin->value)) {
            throw new AdminGuardException(
                'The superadmin account cannot be modified by an administrator.',
                'CANNOT_MODIFY_SUPERADMIN',
            );
        }
    }

    private function archiveListings(User $target): int
    {
        return DB::transaction(function () use ($target): int {
            Property::lockAllOwnedBy($target->id);

            $archived = DB::table('market_activities')
                ->where('user_id', $target->id)
                ->where('status', MarketActivityStatus::ACTIVE->value)
                ->whereNull('deleted_at')
                ->update([
                    'status' => MarketActivityStatus::ARCHIVED->value,
                    'updated_at' => now(),
                ]);

            if ($archived > 0) {
                $this->catalogue->bump(CatalogueCache::LISTINGS);
                $this->mediaVisibility->syncForAgent($target->id);
            }

            return $archived;
        });
    }

    public function reactivate(User $target, User $admin): User
    {
        $target->profile?->forceFill(['status' => ProfileStatus::ACTIVE])->save();

        $this->audit->record($admin, AuditAction::UserReactivated->value, $target);

        return $target->fresh();
    }

    public function assignRole(User $target, Role $role, User $admin): User
    {
        $this->assertNotSuperAdminRole($role);

        DB::table($target->roles()->getTable())->insertOrIgnore([
            'user_id' => $target->id,
            'role_id' => $role->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->audit->record($admin, AuditAction::RoleAssigned->value, $target, ['role' => $role->name]);

        return $target->fresh();
    }

    public function stripRole(User $target, Role $role, User $admin): User
    {
        $this->assertNotSuperAdminRole($role);
        $this->assertNotSuperAdmin($target);

        return DB::transaction(function () use ($target, $role, $admin): User {
            if ($role->name === UserRole::Admin->value && $target->hasExactRole(UserRole::Admin->value)) {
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
