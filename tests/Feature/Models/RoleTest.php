<?php

declare(strict_types=1);

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

describe('Role model', function () {
    it('has the correct fillable attributes', function () {
        $role = new Role;

        expect($role->getFillable())->toBe([
            'name',
            'label',
            'description',
        ]);
    });

    it('uses soft deletes', function () {
        $role = Role::factory()->create();

        $role->delete();

        expect($role->trashed())->toBeTrue();
        expect(Role::withTrashed()->find($role->id))->not->toBeNull();
        expect(Role::find($role->id))->toBeNull();
    });

    it('belongs to many users', function () {
        $role = Role::factory()->create();

        expect($role->users())->toBeInstanceOf(
            \Illuminate\Database\Eloquent\Relations\BelongsToMany::class
        );
    });

    it('can be created with the factory', function () {
        $role = Role::factory()->create();

        expect($role)->toBeInstanceOf(Role::class)
            ->and($role->exists)->toBeTrue()
            ->and($role->name)->toBeString()
            ->and($role->label)->toBeString();
    });

    it('can use the renter factory state', function () {
        $role = Role::factory()->renter()->create();

        expect($role->name)->toBe('renter')
            ->and($role->label)->toBe('Renter');
    });

    it('can use the agent factory state', function () {
        $role = Role::factory()->agent()->create();

        expect($role->name)->toBe('agent')
            ->and($role->label)->toBe('Agent');
    });

    it('can use the admin factory state', function () {
        $role = Role::factory()->admin()->create();

        expect($role->name)->toBe('admin')
            ->and($role->label)->toBe('Admin');
    });
});
