<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class LocationSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $cameroonId = DB::table('locations')->insertGetId([
            'parent_id' => null,
            'type' => 'country',
            'name' => 'Cameroon',
            'lat' => null,
            'long' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $doualaId = DB::table('locations')->insertGetId([
            'parent_id' => $cameroonId,
            'type' => 'city',
            'name' => 'Douala',
            'lat' => 4.0511,
            'long' => 9.7679,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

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
            DB::table('locations')->insert([
                'parent_id' => $doualaId,
                'type' => 'neighborhood',
                'name' => $neighborhood['name'],
                'lat' => $neighborhood['lat'],
                'long' => $neighborhood['long'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
}
