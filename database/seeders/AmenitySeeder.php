<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Amenity;
use App\Models\AmenityCategory;
use Database\Seeders\Support\ReferenceUuid;
use Illuminate\Database\Seeder;

/**
 * Amenities as the client screens name them, in French, grouped under the
 * categories AmenityCategorySeeder creates.
 *
 * `firstOrCreate` rather than `updateOrCreate`: `is_active` is admin-editable,
 * and a seeder that rewrites it would switch an admin's decision back on at the
 * next deploy — the defect filed as #105.
 *
 * `name` is the identity key: renaming a seeded amenity in the admin makes the
 * next deploy recreate the original alongside it. Accepted limitation of
 * name-keyed seeding.
 */
class AmenitySeeder extends Seeder
{
    /** @var array<string, list<string>> */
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
