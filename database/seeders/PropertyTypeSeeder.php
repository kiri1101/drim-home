<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PropertyTypeSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::table('property_types')->insert([
            [
                'name' => 'Room',
                'description' => 'A single room within a shared building.',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Studio',
                'description' => 'A small apartment with a single main room.',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Apartment',
                'description' => 'A self-contained housing unit that occupies only part of a building.',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'House',
                'description' => 'A standalone residential building.',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Land',
                'description' => 'A plot of ground without any buildings.',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Commercial',
                'description' => 'Properties used for business purposes.',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Industrial',
                'description' => 'Properties used for manufacturing or warehousing.',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }
}
