<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    /**
     * Seed the roles table with default roles.
     */
    public function run(): void
    {
        $roles = [
            [
                'name' => 'renter',
                'label' => 'Renter',
                'description' => 'A user looking for properties to rent.',
            ],
            [
                'name' => 'agent',
                'label' => 'Agent',
                'description' => 'A property agent who lists and manages properties.',
            ],
            [
                'name' => 'admin',
                'label' => 'Admin',
                'description' => 'Platform administrator with full access.',
            ],
            [
                'name' => 'superadmin',
                'label' => 'Super Admin',
                'description' => 'Platform owner. Everything an admin can do, plus managing admin accounts and reading the audit log. Assignable only via php artisan superadmin:designate.',
            ],
        ];

        foreach ($roles as $role) {
            Role::updateOrCreate(
                ['name' => $role['name']],
                $role,
            );
        }
    }
}
