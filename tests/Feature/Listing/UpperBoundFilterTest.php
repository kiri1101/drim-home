<?php

declare(strict_types=1);

use App\Models\Location;
use App\Models\MarketActivity;
use App\Models\Property;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Three active listings at 50k / 100k / 150k with 1 / 2 / 3 bedrooms. Every
 * bound below splits them, so a bound that is ignored — rather than rejected
 * — fails these tests too.
 *
 * @return list<MarketActivity>
 */
function upperBoundListings(): array
{
    $location = Location::factory()->create(['lat' => 4.05, 'long' => 9.73]);

    return collect([[50_000, 1], [100_000, 2], [150_000, 3]])
        ->map(fn (array $row): MarketActivity => MarketActivity::factory()->active()->create([
            'price' => $row[0],
            'property_id' => Property::factory()->create([
                'location_id' => $location->id,
                'bedrooms' => $row[1],
            ])->id,
        ]))
        ->all();
}

it('filters the feed by a maximum price sent without a minimum', function (): void {
    [$cheap, $middle] = upperBoundListings();

    $ids = $this->getJson('/api/v1/listings?max_price=100000')->assertOk()->json('data.*.id');

    expect($ids)->toEqualCanonicalizing([$cheap->uuid, $middle->uuid]);
});

it('filters the feed by a maximum bedroom count sent without a minimum', function (): void {
    [$cheap, $middle] = upperBoundListings();

    $ids = $this->getJson('/api/v1/listings?max_bedrooms=2')->assertOk()->json('data.*.id');

    expect($ids)->toEqualCanonicalizing([$cheap->uuid, $middle->uuid]);
});

it('filters map pins by a maximum price sent without a minimum', function (): void {
    [$cheap, $middle] = upperBoundListings();

    $ids = $this->getJson('/api/v1/listings/map?max_price=100000')->assertOk()->json('data.*.id');

    expect($ids)->toEqualCanonicalizing([$cheap->uuid, $middle->uuid]);
});

it('still rejects an upper bound below the lower bound', function (): void {
    $this->getJson('/api/v1/listings?min_price=100000&max_price=50000')
        ->assertUnprocessable()->assertJsonValidationErrors('max_price');
    $this->getJson('/api/v1/listings?min_bedrooms=3&max_bedrooms=1')
        ->assertUnprocessable()->assertJsonValidationErrors('max_bedrooms');
    $this->getJson('/api/v1/listings/map?min_price=100000&max_price=50000')
        ->assertUnprocessable()->assertJsonValidationErrors('max_price');
});
