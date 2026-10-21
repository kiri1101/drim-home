<?php

declare(strict_types=1);

use App\Models\Amenity;
use App\Models\AmenityCategory;
use App\Models\Location;
use App\Models\PropertyType;
use Database\Seeders\AmenityCategorySeeder;
use Database\Seeders\AmenitySeeder;
use Database\Seeders\LocationSeeder;
use Database\Seeders\PropertyTypeSeeder;
use Database\Seeders\Support\ReferenceUuid;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('seeds the Cameroon location tree with coordinates', function (): void {
    $this->seed(LocationSeeder::class);

    $douala = Location::query()->where('name', 'Douala')->first();

    expect($douala)->not->toBeNull()
        ->and($douala->type->value)->toBe('city')
        ->and($douala->lat)->not->toBeNull()
        ->and($douala->long)->not->toBeNull();

    $neighbourhoods = Location::query()->where('parent_id', $douala->id)->get();

    expect($neighbourhoods)->not->toBeEmpty()
        ->and($neighbourhoods->pluck('name'))->toContain('Makepe Missoke');
});

it('seeds amenities under existing categories without touching admin-owned flags', function (): void {
    $this->seed(AmenityCategorySeeder::class);
    $this->seed(AmenitySeeder::class);

    $amenity = Amenity::query()->where('name', 'Eau courante')->first();

    expect($amenity)->not->toBeNull()
        ->and($amenity->amenity_category_id)->not->toBeNull();

    // An admin disabled it; re-seeding must not switch it back on (#105).
    $amenity->update(['is_active' => false]);
    $this->seed(AmenitySeeder::class);

    expect($amenity->fresh()->is_active)->toBeFalse();
});

it('is idempotent: seeding twice creates no duplicates', function (): void {
    $this->seed(AmenityCategorySeeder::class);
    $this->seed(LocationSeeder::class);
    $this->seed(AmenitySeeder::class);

    // The reviewed Douala list (#167), plus Cameroon and Douala themselves.
    $doualaNeighbourhoods = count(file(database_path('seeders/data/douala-neighbourhoods.csv'), FILE_SKIP_EMPTY_LINES)) - 1;

    expect(Location::count())->toBe($doualaNeighbourhoods + 2);

    $amenities = Amenity::count();

    $this->seed(LocationSeeder::class);
    $this->seed(AmenitySeeder::class);

    $cameroon = Location::where('name', 'Cameroon')->firstOrFail();
    $douala = Location::where('name', 'Douala')->firstOrFail();
    $neighbourhoods = Location::where('type', 'neighborhood')->get();

    expect(Location::count())->toBe($doualaNeighbourhoods + 2)
        ->and($douala->parent_id)->toBe($cameroon->id)
        ->and($neighbourhoods)->toHaveCount($doualaNeighbourhoods)
        ->and($neighbourhoods->pluck('parent_id')->unique()->all())->toBe([$douala->id])
        ->and($neighbourhoods->whereNull('lat')->count())->toBe(0)
        ->and($neighbourhoods->whereNull('long')->count())->toBe(0)
        ->and(Location::where('name', 'Douala')->count())->toBe(1)
        ->and(Amenity::count())->toBe($amenities);
});

it('leaves soft-deleted rows deleted and does not duplicate or throw', function (): void {
    $this->seed(AmenityCategorySeeder::class);
    $this->seed(LocationSeeder::class);
    $this->seed(AmenitySeeder::class);

    Amenity::where('name', 'Piscine')->firstOrFail()->delete();
    Location::where('name', 'Makepe Missoke')->firstOrFail()->delete();
    $locations = Location::withTrashed()->count();
    $amenities = Amenity::withTrashed()->count();

    $this->seed(LocationSeeder::class);
    $this->seed(AmenitySeeder::class);

    expect(Amenity::withTrashed()->count())->toBe($amenities)
        ->and(Amenity::where('name', 'Piscine')->count())->toBe(0)
        ->and(Location::withTrashed()->count())->toBe($locations)
        ->and(Location::where('name', 'Makepe Missoke')->count())->toBe(0);
});

it('gives every reference row the uuid of its natural key, so a fresh seed reproduces it', function (): void {
    $this->seed([PropertyTypeSeeder::class, LocationSeeder::class, AmenityCategorySeeder::class, AmenitySeeder::class]);

    PropertyType::all()->each(fn (PropertyType $type) => expect($type->uuid)
        ->toBe(ReferenceUuid::for('property_types', $type->name)));

    AmenityCategory::all()->each(fn (AmenityCategory $category) => expect($category->uuid)
        ->toBe(ReferenceUuid::for('amenity_categories', $category->name)));

    Amenity::with('category')->get()->each(fn (Amenity $amenity) => expect($amenity->uuid)
        ->toBe(ReferenceUuid::for('amenities', "{$amenity->category->name}/{$amenity->name}")));

    $cameroon = Location::query()->whereNull('parent_id')->where('name', 'Cameroon')->sole();
    $douala = Location::query()->where('parent_id', $cameroon->id)->where('name', 'Douala')->sole();

    expect($cameroon->uuid)->toBe(ReferenceUuid::for('locations', 'Cameroon'))
        ->and($douala->uuid)->toBe(ReferenceUuid::for('locations', 'Cameroon/Douala'));

    // A neighbourhood the review renamed keeps the uuid of its old name (#167).
    Location::query()->where('parent_id', $douala->id)->get()->each(fn (Location $hood) => expect($hood->uuid)
        ->toBe(ReferenceUuid::for('locations', 'Cameroon/Douala/'.(LocationSeeder::PINNED_AS[$hood->name] ?? $hood->name))));
});
