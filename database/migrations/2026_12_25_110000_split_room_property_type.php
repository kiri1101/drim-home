<?php

declare(strict_types=1);

use App\Services\Listing\CatalogueCache;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const MODERN_UUID = 'c7bacf7a-9af8-52a7-b195-ac40ba879822';

    private const SIMPLE = ['name' => 'Chambre simple', 'description' => 'A room in a building, with a shared toilet and kitchen.'];

    private const MODERN = ['name' => 'Chambre moderne', 'description' => 'A room in a building, with its own toilet and a kitchen space.'];

    private const ROOM = ['name' => 'Room', 'description' => 'A single room within a shared building.'];

    public function up(): void
    {
        $renamed = DB::table('property_types')->where('name', self::ROOM['name'])->update([...self::SIMPLE, 'updated_at' => now()]);

        if ($renamed === 0) {
            return;
        }

        DB::table('property_types')->insertOrIgnore([
            ...self::MODERN, 'uuid' => self::MODERN_UUID, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->refreshCatalogue();
    }

    public function down(): void
    {
        $simple = DB::table('property_types')->where('name', self::SIMPLE['name'])->value('id');

        if ($simple === null) {
            return;
        }

        $modern = DB::table('property_types')->where('name', self::MODERN['name'])->value('id');

        if ($modern !== null) {
            DB::table('properties')->where('property_type_id', $modern)->update(['property_type_id' => $simple]);
            DB::table('search_preferences')->where('property_type_id', $modern)->update(['property_type_id' => $simple]);
            DB::table('property_types')->where('id', $modern)->delete();
        }

        DB::table('property_types')->where('id', $simple)->update([...self::ROOM, 'updated_at' => now()]);

        $this->refreshCatalogue();
    }

    private function refreshCatalogue(): void
    {
        app(CatalogueCache::class)->bump(CatalogueCache::REFERENCE);
        app(CatalogueCache::class)->bump(CatalogueCache::LISTINGS);
    }
};
