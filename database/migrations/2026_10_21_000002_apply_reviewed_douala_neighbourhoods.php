<?php

declare(strict_types=1);

use App\Services\Listing\CatalogueCache;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Applies the user's review of the Douala list (#167) to a database that was
 * seeded before it, once.
 *
 * Such a database holds the 13 neighbourhoods the seeder used to write. The
 * review renamed two and moved nine:
 * - **Makepe is now "Makepe Missoke"**, at the point the user placed.
 * - **Ndokotti is now "Ndokoti"**, at OpenStreetMap's position. The user found
 *   "Ndokotti" was the same place, misspelled and misplaced.
 *
 * Both are renamed **in place**, keeping their rows, ids and uuids. Every
 * property and saved search that points at them still does, so nothing is
 * re-pointed or retired, and the old names stay as aliases, so typing them
 * still finds the place.
 *
 * Done here rather than in LocationSeeder: the seeder only ever creates, so it
 * can't overwrite a location an admin edits once that exists (#226). The
 * values are frozen in this file, not read from the CSV, so the migration does
 * the same thing whatever the list later becomes.
 *
 * A fresh database has no Douala yet, and this does nothing: the seeder then
 * writes the reviewed list directly.
 */
return new class extends Migration
{
    private const NEIGHBOURHOOD = 'neighborhood';

    /**
     * @var array<string, array{name: string, aliases: list<string>, lat: float, long: float}> old name => after the review
     */
    private const RENAMED = [
        'Makepe' => ['name' => 'Makepe Missoke', 'aliases' => ['Makepe'], 'lat' => 4.0604, 'long' => 9.7379],
        'Ndokotti' => ['name' => 'Ndokoti', 'aliases' => ['Ndokotti'], 'lat' => 4.0434, 'long' => 9.7437],
    ];

    /**
     * @var array<string, array{0: float, 1: float}> name => [lat, long] after the review
     */
    private const MOVED = [
        'Akwa' => [4.0525, 9.6963],
        'Bepanda' => [4.0565, 9.7227],
        'Bonaberi' => [4.0822, 9.6650],
        'Bonanjo' => [4.0430, 9.6865],
        'Deido' => [4.0646, 9.7139],
        'Logpom' => [4.0769, 9.7712],
        'New Bell' => [4.0315, 9.7058],
        'Yassa' => [3.9913, 9.8104],
        'PK14' => [4.0786, 9.7939],
    ];

    /**
     * @var array<string, array{0: float, 1: float}> name => [lat, long] before the review, for down()
     */
    private const BEFORE = [
        'Makepe' => [4.0672, 9.7341],
        'Ndokotti' => [4.0615, 9.7250],
        'Akwa' => [4.0435, 9.6966],
        'Bepanda' => [4.0530, 9.7364],
        'Bonaberi' => [4.0652, 9.6674],
        'Bonanjo' => [4.0282, 9.6897],
        'Deido' => [4.0583, 9.7053],
        'Logpom' => [4.0689, 9.7500],
        'New Bell' => [4.0321, 9.7160],
        'Yassa' => [4.0275, 9.7750],
        'PK14' => [4.0200, 9.7900],
    ];

    public function up(): void
    {
        $douala = $this->doualaId();

        if ($douala === null) {
            return;
        }

        foreach (self::RENAMED as $old => $after) {
            if ($this->neighbourhoods($douala)->where('name', $after['name'])->exists()) {
                throw new RuntimeException(
                    "Cannot rename {$old} to {$after['name']}: a neighbourhood with that name already exists. "
                    .'Nothing has been changed. Point what references one of them at the other, delete the spare, then run this again.'
                );
            }
        }

        foreach (self::RENAMED as $old => $after) {
            $this->neighbourhoods($douala)->where('name', $old)->update([
                'name' => $after['name'],
                'aliases' => json_encode($after['aliases']),
                'lat' => $after['lat'],
                'long' => $after['long'],
                'updated_at' => now(),
            ]);
        }

        foreach (self::MOVED as $name => [$lat, $long]) {
            $this->neighbourhoods($douala)->where('name', $name)->update(['lat' => $lat, 'long' => $long, 'updated_at' => now()]);
        }

        $this->refreshCatalogue();
    }

    public function down(): void
    {
        $douala = $this->doualaId();

        if ($douala === null) {
            return;
        }

        foreach (self::RENAMED as $old => $after) {
            [$lat, $long] = self::BEFORE[$old];

            $this->neighbourhoods($douala)->where('name', $after['name'])->update([
                'name' => $old, 'aliases' => null, 'lat' => $lat, 'long' => $long, 'updated_at' => now(),
            ]);
        }

        foreach (array_keys(self::MOVED) as $name) {
            [$lat, $long] = self::BEFORE[$name];

            $this->neighbourhoods($douala)->where('name', $name)->update(['lat' => $lat, 'long' => $long, 'updated_at' => now()]);
        }

        $this->refreshCatalogue();
    }

    private function doualaId(): ?int
    {
        $id = DB::table('locations')->where('type', 'city')->where('name', 'Douala')->value('id');

        return $id === null ? null : (int) $id;
    }

    private function neighbourhoods(int $douala): Builder
    {
        return DB::table('locations')->where('parent_id', $douala)->where('type', self::NEIGHBOURHOOD);
    }

    /**
     * Query-builder writes fire no model events, so the cached location tree
     * is emptied here, as the bulk paths elsewhere do.
     */
    private function refreshCatalogue(): void
    {
        app(CatalogueCache::class)->bump(CatalogueCache::LISTINGS);
    }
};
