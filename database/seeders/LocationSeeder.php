<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\LocationType;
use App\Models\Location;
use Database\Seeders\Support\ReferenceUuid;
use Illuminate\Database\Seeder;

/**
 * Seeds the Cameroon -> Douala -> neighbourhood tree.
 *
 * Goes through the model (not the query builder) so HasUuid fills the NOT NULL
 * uuid column, and uses `withTrashed()->firstOrCreate` so it is safe to run on
 * every deploy. `withTrashed` is the part that carries the behaviour: without
 * it a location an admin soft-deleted is invisible to the lookup, so the next
 * deploy would create a fresh copy and silently undo the deletion (#105).
 *
 * `name` (within a parent) is the identity key: renaming a seeded location in
 * the admin makes the next deploy recreate the original alongside it. Accepted
 * limitation of name-keyed seeding.
 */
class LocationSeeder extends Seeder
{
    public function run(): void
    {
        $cameroon = ReferenceUuid::pinned('locations', 'Cameroon', fn () => Location::withTrashed()->firstOrCreate(
            ['parent_id' => null, 'type' => LocationType::Country, 'name' => 'Cameroon'],
        ));

        $douala = ReferenceUuid::pinned('locations', 'Cameroon/Douala', fn () => Location::withTrashed()->firstOrCreate(
            ['parent_id' => $cameroon->id, 'type' => LocationType::City, 'name' => 'Douala'],
            ['lat' => 4.0511, 'long' => 9.7679],
        ));

        /** @var list<array{name: string, lat: float, long: float}> $neighborhoods */
        $neighborhoods = [
            ['name' => 'Akwa', 'lat' => 4.0435, 'long' => 9.6966],
            ['name' => 'Bonanjo', 'lat' => 4.0282, 'long' => 9.6897],
            ['name' => 'Bonapriso', 'lat' => 4.0208, 'long' => 9.6964],
            ['name' => 'Deido', 'lat' => 4.0583, 'long' => 9.7053],
            ['name' => 'Makepe', 'lat' => 4.0672, 'long' => 9.7341],
            ['name' => 'Kotto', 'lat' => 4.0592, 'long' => 9.7530],
            ['name' => 'Logpom', 'lat' => 4.0689, 'long' => 9.7500],
            ['name' => 'Ndokotti', 'lat' => 4.0615, 'long' => 9.7250],
            ['name' => 'Bepanda', 'lat' => 4.0530, 'long' => 9.7364],
            ['name' => 'New Bell', 'lat' => 4.0321, 'long' => 9.7160],
            ['name' => 'Bonaberi', 'lat' => 4.0652, 'long' => 9.6674],
            ['name' => 'Yassa', 'lat' => 4.0275, 'long' => 9.7750],
            ['name' => 'PK14', 'lat' => 4.0200, 'long' => 9.7900],
        ];

        foreach ($neighborhoods as $neighborhood) {
            ReferenceUuid::pinned('locations', "Cameroon/Douala/{$neighborhood['name']}", fn () => Location::withTrashed()->firstOrCreate(
                ['parent_id' => $douala->id, 'type' => LocationType::Neighborhood, 'name' => $neighborhood['name']],
                ['lat' => $neighborhood['lat'], 'long' => $neighborhood['long']],
            ));
        }
    }
}
