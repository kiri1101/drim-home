<?php

declare(strict_types=1);

use App\Enums\LocationType;
use App\Models\Location;
use App\Models\Property;
use Database\Seeders\LocationSeeder;
use Database\Seeders\Support\ReferenceUuid;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * #167: the reviewed Douala list (C2, Task N2).
 *
 * Two kinds of database meet this change. A fresh one gets the list from the
 * seeder. One seeded before the review already holds the old 13, and the
 * review renamed two of them and moved nine: a one-time migration applies that,
 * in place, so whatever already points at those rows keeps pointing at them.
 */

/** @return Collection<int, Location> */
function doualaNeighbourhoods(): Collection
{
    return Location::query()->where('type', LocationType::Neighborhood)->get();
}

function reviewedListRowCount(): int
{
    return count(file(database_path('seeders/data/douala-neighbourhoods.csv'), FILE_SKIP_EMPTY_LINES)) - 1;
}

function reviewMigration(): Migration
{
    return require database_path('migrations/2026_10_21_000002_apply_reviewed_douala_neighbourhoods.php');
}

/**
 * The tree as the seeder wrote it before the review: the 13, with their names,
 * positions and pinned uuids.
 *
 * @return array<string, Location> by name
 */
function seedPreReviewDouala(): array
{
    $cameroon = ReferenceUuid::pinned('locations', 'Cameroon', fn () => Location::create(
        ['parent_id' => null, 'type' => LocationType::Country, 'name' => 'Cameroon'],
    ));
    $douala = ReferenceUuid::pinned('locations', 'Cameroon/Douala', fn () => Location::create(
        ['parent_id' => $cameroon->id, 'type' => LocationType::City, 'name' => 'Douala', 'lat' => 4.0511, 'long' => 9.7679],
    ));

    $before = [
        'Akwa' => [4.0435, 9.6966], 'Bonanjo' => [4.0282, 9.6897], 'Bonapriso' => [4.0208, 9.6964],
        'Deido' => [4.0583, 9.7053], 'Makepe' => [4.0672, 9.7341], 'Kotto' => [4.0592, 9.7530],
        'Logpom' => [4.0689, 9.7500], 'Ndokotti' => [4.0615, 9.7250], 'Bepanda' => [4.0530, 9.7364],
        'New Bell' => [4.0321, 9.7160], 'Bonaberi' => [4.0652, 9.6674], 'Yassa' => [4.0275, 9.7750],
        'PK14' => [4.0200, 9.7900],
    ];

    $rows = [];
    foreach ($before as $name => [$lat, $long]) {
        $rows[$name] = ReferenceUuid::pinned('locations', "Cameroon/Douala/{$name}", fn () => Location::create(
            ['parent_id' => $douala->id, 'type' => LocationType::Neighborhood, 'name' => $name, 'lat' => $lat, 'long' => $long],
        ));
    }

    return $rows;
}

// ── A fresh database: the seeder ──────────────────────────────────

it('seeds every neighbourhood in the reviewed list', function () {
    $this->seed(LocationSeeder::class);

    expect(doualaNeighbourhoods())->toHaveCount(reviewedListRowCount());
});

it('keeps the pinned uuid of a neighbourhood that was already seeded', function () {
    $this->seed(LocationSeeder::class);

    expect(Location::query()->where('name', 'Akwa')->value('uuid'))
        ->toBe(ReferenceUuid::for('locations', 'Cameroon/Douala/Akwa'));
});

it('gives the two renamed neighbourhoods the uuids they had under their old names', function () {
    $this->seed(LocationSeeder::class);

    expect(Location::query()->where('name', 'Makepe Missoke')->value('uuid'))
        ->toBe(ReferenceUuid::for('locations', 'Cameroon/Douala/Makepe'))
        ->and(Location::query()->where('name', 'Ndokoti')->value('uuid'))
        ->toBe(ReferenceUuid::for('locations', 'Cameroon/Douala/Ndokotti'));
});

it('is safe to run twice', function () {
    $this->seed(LocationSeeder::class);
    $this->seed(LocationSeeder::class);

    expect(doualaNeighbourhoods())->toHaveCount(reviewedListRowCount());
});

it('never overwrites an alternative spelling an admin set', function () {
    $this->seed(LocationSeeder::class);
    Location::query()->where('name', 'Bepanda')->firstOrFail()->forceFill(['aliases' => ['Bepanda Omnisport']])->save();

    $this->seed(LocationSeeder::class);

    expect(Location::query()->where('name', 'Bepanda')->firstOrFail()->aliases)->toBe(['Bepanda Omnisport']);
});

it('sends alternative spellings in the location tree', function () {
    $this->seed(LocationSeeder::class);

    $douala = collect($this->getJson('/api/v1/locations/tree')->assertOk()->json('data.0.children.0.children'));

    expect($douala->firstWhere('name', 'Ndogbong')['aliases'])->toContain('Ndobong')
        ->and($douala->firstWhere('name', 'Akwa')['aliases'])->toBe([]);
});

// ── A database seeded before the review: the migration ────────────

it('renames Makepe and Ndokotti in place, so what points at them still does', function () {
    $before = seedPreReviewDouala();
    $property = Property::factory()->create(['location_id' => $before['Ndokotti']->id]);

    reviewMigration()->up();

    $ndokoti = Location::query()->findOrFail($before['Ndokotti']->id);
    $makepe = Location::query()->findOrFail($before['Makepe']->id);

    expect($ndokoti->name)->toBe('Ndokoti')
        ->and($ndokoti->aliases)->toBe(['Ndokotti'])
        ->and($makepe->name)->toBe('Makepe Missoke')
        ->and($makepe->aliases)->toBe(['Makepe'])
        ->and($property->fresh()->location_id)->toBe($before['Ndokotti']->id)
        ->and(Location::query()->whereIn('name', ['Makepe', 'Ndokotti'])->exists())->toBeFalse();
});

it('moves the positions the review corrected', function () {
    $before = seedPreReviewDouala();

    reviewMigration()->up();

    expect([(float) $before['Yassa']->fresh()->lat, (float) $before['Yassa']->fresh()->long])->toBe([3.9913, 9.8104])
        ->and([(float) $before['Deido']->fresh()->lat, (float) $before['Deido']->fresh()->long])->toBe([4.0646, 9.7139])
        ->and([(float) $before['Bonapriso']->fresh()->lat, (float) $before['Bonapriso']->fresh()->long])->toBe([4.0208, 9.6964]);
});

it('then lets the seeder add the rest without recreating a renamed row', function () {
    seedPreReviewDouala();

    reviewMigration()->up();
    $this->seed(LocationSeeder::class);

    $names = doualaNeighbourhoods()->pluck('name');

    expect($names)->toHaveCount(reviewedListRowCount())
        ->and($names->duplicates())->toBeEmpty()
        ->and($names)->not->toContain('Makepe')
        ->and($names)->not->toContain('Ndokotti');
});

it('can be rolled back to the names and positions before the review', function () {
    $before = seedPreReviewDouala();

    reviewMigration()->up();
    reviewMigration()->down();

    expect($before['Makepe']->fresh()->name)->toBe('Makepe')
        ->and($before['Ndokotti']->fresh()->name)->toBe('Ndokotti')
        ->and($before['Ndokotti']->fresh()->aliases)->toBeNull()
        ->and([(float) $before['Yassa']->fresh()->lat, (float) $before['Yassa']->fresh()->long])->toBe([4.0275, 9.775]);
});

it('does nothing on a database the seeder has not run on yet', function () {
    reviewMigration()->up();

    expect(Location::query()->count())->toBe(0);
});
