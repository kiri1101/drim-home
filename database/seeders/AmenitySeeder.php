<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Amenity;
use App\Models\AmenityCategory;
use Database\Seeders\Support\ReferenceUuid;
use Illuminate\Database\Seeder;

class AmenitySeeder extends Seeder
{
    private const AMENITIES = [
        'Utility' => ['Eau courante', 'Compteur prépayé', 'Groupe électrogène', 'Climatisation'],
        'Security' => ['Gardien', 'Portail automatique', 'Caméras'],
        'Luxury' => ['Piscine', 'Balcon', 'Parking', 'Ascenseur'],
    ];

    public function run(): void
    {
        foreach (self::AMENITIES as $categoryName => $names) {
            $category = AmenityCategory::query()->where('name', $categoryName)->first();

            if ($category === null) {
                continue;
            }

            foreach ($names as $name) {
                ReferenceUuid::pinned('amenities', "{$categoryName}/{$name}", fn () => Amenity::withTrashed()->firstOrCreate(
                    ['name' => $name],
                    ['amenity_category_id' => $category->id, 'is_active' => true],
                ));
            }
        }
    }
}
