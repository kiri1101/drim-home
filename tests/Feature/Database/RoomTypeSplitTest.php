<?php

declare(strict_types=1);

use App\Models\Property;
use App\Models\PropertyType;
use App\Models\SearchPreference;
use Database\Seeders\PropertyTypeSeeder;
use Database\Seeders\Support\ReferenceUuid;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function roomTypeSplit(): object
{
    return require database_path('migrations/2026_12_25_110000_split_room_property_type.php');
}

function oldRoomType(): PropertyType
{
    return ReferenceUuid::pinned('property_types', 'Room', fn (): PropertyType => PropertyType::create([
        'name' => 'Room', 'description' => 'A single room within a shared building.',
    ]));
}

it('turns the old room type into a chambre simple and adds the chambre moderne', function (): void {
    $room = oldRoomType();
    $property = Property::factory()->create(['property_type_id' => $room->id]);

    roomTypeSplit()->up();

    expect($room->fresh()->name)->toBe('Chambre simple')
        ->and($room->fresh()->uuid)->toBe(ReferenceUuid::for('property_types', 'Room'))
        ->and($property->fresh()->property_type_id)->toBe($room->id)
        ->and(PropertyType::where('name', 'Chambre moderne')->sole()->uuid)
        ->toBe(ReferenceUuid::for('property_types', 'Chambre moderne'));
});

it('leaves a database without the old type to the seeder', function (): void {
    roomTypeSplit()->up();

    expect(DB::table('property_types')->count())->toBe(0);
});

it('gives a migrated and a fresh database the same types', function (): void {
    $rows = fn (): array => DB::table('property_types')->orderBy('name')->pluck('uuid', 'name')->all();

    $this->seed(PropertyTypeSeeder::class);
    $fresh = $rows();

    DB::table('property_types')->delete();
    oldRoomType();
    roomTypeSplit()->up();
    $this->seed(PropertyTypeSeeder::class);

    expect($rows())->toBe($fresh)
        ->and($fresh)->toHaveKeys(['Chambre simple', 'Chambre moderne'])
        ->and($fresh)->not->toHaveKey('Room');
});

it('puts every chambre moderne back under room when rolled back', function (): void {
    $room = oldRoomType();
    roomTypeSplit()->up();
    $modern = PropertyType::where('name', 'Chambre moderne')->sole();
    $property = Property::factory()->create(['property_type_id' => $modern->id]);
    $search = SearchPreference::factory()->create(['property_type_id' => $modern->id]);

    roomTypeSplit()->down();

    expect($room->fresh()->name)->toBe('Room')
        ->and($property->fresh()->property_type_id)->toBe($room->id)
        ->and($search->fresh()->property_type_id)->toBe($room->id)
        ->and(DB::table('property_types')->where('name', 'Chambre moderne')->exists())->toBeFalse();
});
