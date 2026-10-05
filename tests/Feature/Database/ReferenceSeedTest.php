<?php

declare(strict_types=1);

use App\Models\Amenity;
use App\Models\Location;
use Database\Seeders\AmenityCategorySeeder;
use Database\Seeders\AmenitySeeder;
use Database\Seeders\LocationSeeder;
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
        ->and($neighbourhoods->pluck('name'))->toContain('Makepe');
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
