<?php

declare(strict_types=1);

use App\Models\Role;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

describe('RoleSeeder', function () {
    it('seeds the four default roles', function () {
        $this->seed(RoleSeeder::class);

        expect(Role::count())->toBe(4);
        expect(Role::pluck('name')->sort()->values()->all())
            ->toBe(['admin', 'agent', 'renter', 'superadmin']);
    });

    it('uses updateOrCreate so running twice does not duplicate', function () {
        $this->seed(RoleSeeder::class);
        $this->seed(RoleSeeder::class);

        expect(Role::count())->toBe(4);
    });

    it('seeds superadmin as a role nobody holds by default', function () {
        // The row exists so the console command has something to attach, but
        // holding it requires `php artisan superadmin:designate` — it is never
        // granted through the API. See UserModerationService.
        $this->seed(RoleSeeder::class);

        expect(Role::where('name', 'superadmin')->firstOrFail()->users()->count())->toBe(0);
    });

    it('seeds the renter role with correct label and description', function () {
        $this->seed(RoleSeeder::class);

        $role = Role::where('name', 'renter')->first();

        expect($role->label)->toBe('Renter')
            ->and($role->description)->toBe('A user looking for properties to rent.');
    });

    it('seeds the agent role with correct label and description', function () {
        $this->seed(RoleSeeder::class);

        $role = Role::where('name', 'agent')->first();

        expect($role->label)->toBe('Agent')
            ->and($role->description)->toBe('A property agent who lists and manages properties.');
    });

    it('seeds the admin role with correct label and description', function () {
        $this->seed(RoleSeeder::class);

        $role = Role::where('name', 'admin')->first();

        expect($role->label)->toBe('Admin')
            ->and($role->description)->toBe('Platform administrator with full access.');
    });
});
