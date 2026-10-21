<?php

declare(strict_types=1);

use App\Enums\LocationType;
use App\Models\Location;
use App\Models\User;
use Database\Seeders\LocationSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

/*
 * Agent areas as neighbourhood references (#167, C2 Task N3).
 *
 * An agent picks their areas from the reviewed Douala list, so `zone_coverage`
 * now holds location uuids rather than free text. A place the list lacks goes
 * in `zone_proposals`, for an admin to add (#226). The public still sees
 * names; the owner gets the references too, to fill the picker back in.
 */

beforeEach(function (): void {
    $this->seed([RoleSeeder::class, LocationSeeder::class]);
    Notification::fake();
});

function neighbourhoodUuid(string $name): string
{
    return Location::query()->where('type', LocationType::Neighborhood)->where('name', $name)->valueOrFail('uuid');
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function zoneAgentSignUp(array $overrides = []): array
{
    return array_merge([
        'first_name' => 'Ama',
        'last_name' => 'Nguema',
        'email' => 'zones@example.test',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'agency_name' => 'Nguema Immobilier',
        'zone_coverage' => [neighbourhoodUuid('Bonanjo'), neighbourhoodUuid('Akwa')],
    ], $overrides);
}

function zoneConversionMigration(): Migration
{
    return require database_path('migrations/2026_10_21_000004_convert_zone_coverage_to_references.php');
}

// ── Picking areas ─────────────────────────────────────────────────

it('stores the neighbourhoods an agent picks as references', function () {
    $this->postJson('/api/v1/auth/register/agent', zoneAgentSignUp())->assertCreated();

    expect(User::query()->where('email', 'zones@example.test')->firstOrFail()->profile->zone_coverage)
        ->toBe([neighbourhoodUuid('Bonanjo'), neighbourhoodUuid('Akwa')]);
});

it('refuses a uuid that is not a live neighbourhood', function (Closure $uuid) {
    $this->postJson('/api/v1/auth/register/agent', zoneAgentSignUp(['zone_coverage' => [$uuid()]]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['zone_coverage.0']);
})->with([
    'a city' => [fn (): string => Location::query()->where('name', 'Douala')->valueOrFail('uuid')],
    'a deleted neighbourhood' => [function (): string {
        $deleted = Location::query()->where('name', 'Yassa')->firstOrFail();
        $deleted->delete();

        return $deleted->uuid;
    }],
    'an unknown uuid' => [fn (): string => '0f8fad5b-d9cb-469f-a165-70867728950e'],
]);

it('accepts an agent whose only area is a proposal', function () {
    $this->postJson('/api/v1/auth/register/agent', zoneAgentSignUp([
        'zone_coverage' => [],
        'zone_proposals' => ['Quartier Inconnu'],
    ]))->assertCreated();

    expect(User::query()->where('email', 'zones@example.test')->firstOrFail()->profile)
        ->zone_coverage->toBe([])
        ->zone_proposals->toBe(['Quartier Inconnu']);
});

it('refuses an agent with no area at all', function () {
    $this->postJson('/api/v1/auth/register/agent', zoneAgentSignUp(['zone_coverage' => [], 'zone_proposals' => []]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['zone_coverage']);
});

// ── Reading them back ─────────────────────────────────────────────

it('shows names to the public and references with proposals to the owner', function () {
    $agent = User::factory()->withRole('agent')->identityVerified()->publishingEnabled()->create();
    $agent->profile->forceFill([
        'zone_coverage' => [neighbourhoodUuid('Makepe Missoke'), neighbourhoodUuid('Bonamoussadi')],
        'zone_proposals' => ['Quartier Inconnu'],
    ])->save();

    $this->getJson("/api/v1/agents/{$agent->uuid}")
        ->assertOk()
        ->assertJsonPath('data.profile.zone_coverage', ['Makepe Missoke', 'Bonamoussadi'])
        ->assertJsonMissingPath('data.profile.zone_proposals');

    $this->actingAs($agent)->getJson('/api/v1/profile')
        ->assertOk()
        ->assertJsonPath('data.zone_coverage', ['Makepe Missoke', 'Bonamoussadi'])
        ->assertJsonPath('data.zones', [
            ['id' => neighbourhoodUuid('Makepe Missoke'), 'name' => 'Makepe Missoke'],
            ['id' => neighbourhoodUuid('Bonamoussadi'), 'name' => 'Bonamoussadi'],
        ])
        ->assertJsonPath('data.zone_proposals', ['Quartier Inconnu']);
});

it('sends an agent\'s areas and proposals with the account', function () {
    $agent = User::factory()->withRole('agent')->create();
    $agent->profile->forceFill(['zone_coverage' => [neighbourhoodUuid('Akwa')], 'zone_proposals' => ['Quartier Inconnu']])->save();
    $renter = User::factory()->create();

    $this->actingAs($agent)->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.zones', [['id' => neighbourhoodUuid('Akwa'), 'name' => 'Akwa']])
        ->assertJsonPath('data.zone_proposals', ['Quartier Inconnu']);

    $this->actingAs($renter)->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.zones', null)
        ->assertJsonPath('data.zone_proposals', null);
});

// ── Converting what agents already declared ───────────────────────

it('converts stored names to references and keeps the rest as proposals', function () {
    $agent = User::factory()->withRole('agent')->create();
    DB::table('profiles')->where('id', $agent->profile->id)
        ->update(['zone_coverage' => json_encode(['Akwa', 'ndobong', 'Makepe', 'Quartier Inconnu'])]);

    zoneConversionMigration()->up();

    expect($agent->profile->fresh())
        ->zone_coverage->toBe([neighbourhoodUuid('Akwa'), neighbourhoodUuid('Ndogbong'), neighbourhoodUuid('Makepe Missoke')])
        ->zone_proposals->toBe(['Quartier Inconnu']);
});

it('refuses to convert before the full list is seeded', function () {
    Location::query()->where('type', LocationType::Neighborhood)->whereNotIn('name', ['Akwa', 'Bonanjo'])->forceDelete();
    $agent = User::factory()->withRole('agent')->create();
    DB::table('profiles')->where('id', $agent->profile->id)->update(['zone_coverage' => json_encode(['Akwa'])]);

    expect(fn () => zoneConversionMigration()->up())->toThrow(RuntimeException::class)
        ->and($agent->profile->fresh()->zone_coverage)->toBe(['Akwa']);
});
