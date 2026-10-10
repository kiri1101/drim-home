<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\PropertyType;
use Database\Seeders\Support\ReferenceUuid;
use Illuminate\Database\Seeder;

class PropertyTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            ['name' => 'Room',       'description' => 'A single room within a shared building.'],
            ['name' => 'Studio',     'description' => 'A small apartment with a single main room.'],
            ['name' => 'Apartment',  'description' => 'A self-contained housing unit that occupies only part of a building.'],
            ['name' => 'House',      'description' => 'A standalone residential building.'],
            ['name' => 'Land',       'description' => 'A plot of ground without any buildings.'],
            ['name' => 'Commercial', 'description' => 'Properties used for business purposes.'],
            ['name' => 'Industrial', 'description' => 'Properties used for manufacturing or warehousing.'],
        ];

        foreach ($types as $type) {
            ReferenceUuid::pinned('property_types', $type['name'], fn () => PropertyType::updateOrCreate(
                ['name' => $type['name']],
                $type,
            ));
        }
    }
}
