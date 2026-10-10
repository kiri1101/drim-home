<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\AmenityCategory;
use Database\Seeders\Support\ReferenceUuid;
use Illuminate\Database\Seeder;

class AmenityCategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['name' => 'Utility',  'is_active' => true],
            ['name' => 'Security', 'is_active' => true],
            ['name' => 'Luxury',   'is_active' => true],
        ];

        foreach ($categories as $category) {
            ReferenceUuid::pinned('amenity_categories', $category['name'], fn () => AmenityCategory::updateOrCreate(
                ['name' => $category['name']],
                $category,
            ));
        }
    }
}
