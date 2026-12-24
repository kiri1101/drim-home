<?php

declare(strict_types=1);

use App\Services\Listing\CatalogueCache;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const NEIGHBOURHOOD = 'neighborhood';

    private const RENAMED = [
        'Makepe' => ['name' => 'Makepe Missoke', 'aliases' => ['Makepe'], 'lat' => 4.0604, 'long' => 9.7379],
        'Ndokotti' => ['name' => 'Ndokoti', 'aliases' => ['Ndokotti'], 'lat' => 4.0434, 'long' => 9.7437],
    ];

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

    private function refreshCatalogue(): void
    {
        app(CatalogueCache::class)->bump(CatalogueCache::LISTINGS);
    }
};
