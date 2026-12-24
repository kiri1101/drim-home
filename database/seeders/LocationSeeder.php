<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\LocationType;
use App\Models\Location;
use Database\Seeders\Support\ReferenceUuid;
use Illuminate\Database\Seeder;
use SplFileObject;

class LocationSeeder extends Seeder
{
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

            if ($location->aliases === null) {
                $location->forceFill(['aliases' => $neighbourhood['aliases']])->save();
            }
        }
    }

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
