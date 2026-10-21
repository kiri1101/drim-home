<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\LocationType;
use App\Models\Location;
use Database\Seeders\Support\ReferenceUuid;
use Illuminate\Database\Seeder;
use SplFileObject;

/**
 * Seeds the Cameroon -> Douala -> neighbourhood tree.
 *
 * Douala's neighbourhoods come from `data/douala-neighbourhoods.csv`, the list
 * the user reviewed row by row (#167): OpenStreetMap's quarters merged with the
 * platform's original 13, corrected by hand. Names and positions © OpenStreetMap
 * contributors, ODbL.
 *
 * Goes through the model (not the query builder) so HasUuid fills the NOT NULL
 * uuid column, and uses `withTrashed()->firstOrCreate` so it is safe to run on
 * every deploy. `withTrashed` is the part that carries the behaviour: without
 * it a location an admin soft-deleted is invisible to the lookup, so the next
 * deploy would create a fresh copy and silently undo the deletion (#105).
 *
 * It only ever creates. An existing row keeps its position and, once set, its
 * aliases: those belong to whoever edits locations, and the review's own
 * changes to existing rows went in through a one-time migration instead
 * (`apply_reviewed_douala_neighbourhoods`).
 *
 * `name` (within a parent) is the identity key: renaming a seeded location in
 * the admin makes the next deploy recreate the original alongside it. Accepted
 * limitation of name-keyed seeding.
 */
class LocationSeeder extends Seeder
{
    /**
     * Neighbourhoods the review renamed, pinned under their old names so a
     * fresh database gets the uuids a migrated one kept.
     *
     * @var array<string, string> name => name it was pinned under
     */
    public const PINNED_AS = [
        'Makepe Missoke' => 'Makepe',
        'Ndokoti' => 'Ndokotti',
    ];

    public function run(): void
    {
        $cameroon = ReferenceUuid::pinned('locations', 'Cameroon', fn () => Location::withTrashed()->firstOrCreate(
            ['parent_id' => null, 'type' => LocationType::Country, 'name' => 'Cameroon'],
        ));

        $douala = ReferenceUuid::pinned('locations', 'Cameroon/Douala', fn () => Location::withTrashed()->firstOrCreate(
            ['parent_id' => $cameroon->id, 'type' => LocationType::City, 'name' => 'Douala'],
            ['lat' => 4.0511, 'long' => 9.7679],
        ));

        foreach ($this->doualaNeighbourhoods() as $neighbourhood) {
            $pinnedAs = self::PINNED_AS[$neighbourhood['name']] ?? $neighbourhood['name'];

            $location = ReferenceUuid::pinned('locations', "Cameroon/Douala/{$pinnedAs}", fn () => Location::withTrashed()->firstOrCreate(
                ['parent_id' => $douala->id, 'type' => LocationType::Neighborhood, 'name' => $neighbourhood['name']],
                ['aliases' => $neighbourhood['aliases'], 'lat' => $neighbourhood['lat'], 'long' => $neighbourhood['lng']],
            ));

            // A row seeded before aliases existed gets them once; a set value is never overwritten.
            if ($location->aliases === null) {
                $location->forceFill(['aliases' => $neighbourhood['aliases']])->save();
            }
        }
    }

    /**
     * @return list<array{name: string, lat: float, lng: float, aliases: list<string>}>
     */
    private function doualaNeighbourhoods(): array
    {
        $file = new SplFileObject(database_path('seeders/data/douala-neighbourhoods.csv'));
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::READ_AHEAD | SplFileObject::DROP_NEW_LINE);

        $rows = [];
        $header = null;

        foreach ($file as $fields) {
            if ($header === null) {
                $header = $fields;

                continue;
            }

            $row = array_combine($header, $fields);

            $rows[] = [
                'name' => $row['name'],
                'lat' => (float) $row['lat'],
                'lng' => (float) $row['lng'],
                'aliases' => $row['aliases'] === '' ? [] : explode('|', $row['aliases']),
            ];
        }

        return $rows;
    }
}
