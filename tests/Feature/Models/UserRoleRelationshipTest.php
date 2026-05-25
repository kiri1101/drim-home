<?php

declare(strict_types=1);

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

describe('User-Role relationship', function () {
    beforeEach(function () {
        $this->seed(RoleSeeder::class);
    });

    it('allows a user to have multiple roles', function () {
        $user = User::factory()->create();
        $user->assignRole('renter');
        $user->assignRole('agent');

        expect($user->roles)->toHaveCount(2);
    });

    it('allows a role to have multiple users', function () {
        $users = User::factory()->count(3)->create();

        foreach ($users as $user) {
            $user->assignRole('renter');
        }

        $role = Role::where('name', 'renter')->first();

        expect($role->users)->toHaveCount(3);
    });

    it('does not create duplicates when assigning the same role twice', function () {
        $user = User::factory()->create();
        $user->assignRole('admin');
        $user->assignRole('admin');

        expect($user->roles)->toHaveCount(1);

        $pivotCount = DB::table('role_user')
            ->where('user_id', $user->id)
            ->count();

        expect($pivotCount)->toBe(1);
    });

    it('returns false for hasRole on unassigned roles', function () {
        $user = User::factory()->create();
        $user->assignRole('renter');

        expect($user->hasRole('renter'))->toBeTrue()
            ->and($user->hasRole('agent'))->toBeFalse()
            ->and($user->hasRole('admin'))->toBeFalse();
    });

    it('records timestamps on the pivot table', function () {
        $user = User::factory()->create();
        $user->assignRole('renter');

        $pivot = $user->roles->first()->pivot;

        expect($pivot->created_at)->not->toBeNull()
            ->and($pivot->updated_at)->not->toBeNull();
    });
});
