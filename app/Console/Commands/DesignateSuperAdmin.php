<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\Role;
use App\Models\User;
use App\Services\Admin\UserModerationService;
use Illuminate\Console\Command;

use function Laravel\Prompts\confirm;

/**
 * The only way to grant the superadmin role.
 *
 * Deliberately a console command and not an endpoint: holding it should require
 * shell access to the server, which is a different credential from an admin
 * login. See {@see UserModerationService} for the API-side
 * refusal.
 */
class DesignateSuperAdmin extends Command
{
    protected $signature = 'superadmin:designate {email : The email address of the account to promote}
                            {--revoke : Remove the role from this account instead}';

    protected $description = 'Grant or revoke the superadmin role (console only — never exposed over the API)';

    public function handle(): int
    {
        $user = User::query()->where('email', $this->argument('email'))->first();

        if ($user === null) {
            $this->error("No account found for {$this->argument('email')}.");

            return self::FAILURE;
        }

        $role = Role::query()->where('name', UserRole::SuperAdmin->value)->first();

        if ($role === null) {
            $this->error('The superadmin role is missing. Run `php artisan db:seed --class=RoleSeeder` first.');

            return self::FAILURE;
        }

        return $this->option('revoke')
            ? $this->revoke($user, $role)
            : $this->grant($user, $role);
    }

    private function grant(User $user, Role $role): int
    {
        if ($user->hasExactRole(UserRole::SuperAdmin->value)) {
            $this->info("{$user->email} is already the superadmin.");

            return self::SUCCESS;
        }

        /*
         * The model is a single owner. Nothing in the schema enforces that — a
         * unique constraint on a pivot row for one specific role is not
         * expressible — so this is where it is upheld, and it warns rather than
         * refuses because a deliberate handover has to be possible.
         */
        $existing = User::query()
            ->whereHas('roles', fn ($query) => $query->where('name', UserRole::SuperAdmin->value))
            ->get();

        if ($existing->isNotEmpty()) {
            $this->warn('A superadmin already exists: '.$existing->pluck('email')->implode(', '));
            $this->warn('The intended model is a single owner. Revoke the existing one unless you mean to have two.');

            if (! confirm('Continue anyway?', default: false)) {
                return self::FAILURE;
            }
        }

        $user->roles()->syncWithoutDetaching([$role->id]);

        $this->info("{$user->email} is now the superadmin.");

        return self::SUCCESS;
    }

    private function revoke(User $user, Role $role): int
    {
        if (! $user->hasExactRole(UserRole::SuperAdmin->value)) {
            $this->error("{$user->email} does not hold the superadmin role.");

            return self::FAILURE;
        }

        $user->roles()->detach($role->id);

        $this->info("Superadmin revoked from {$user->email}.");

        return self::SUCCESS;
    }
}
