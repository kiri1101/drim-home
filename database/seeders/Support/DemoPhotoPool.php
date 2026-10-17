<?php

declare(strict_types=1);

namespace Database\Seeders\Support;

use RuntimeException;

/**
 * The demo catalogue's stock photos (Phase C1, spec §4): 82 openly licensed
 * photos (Openverse: CC0, public domain, CC BY, CC BY-SA) in
 * `database/seeders/demo-photos/`, shared by every demo media row through
 * `media.pool_key`.
 *
 * Which photo fills a slot is a function of the property type, the slot's
 * caption, the listing's seed and the position alone. So the 5,000-listing
 * catalogue comes out identical on every run, and every count the client's
 * tests assert stays put.
 */
final class DemoPhotoPool
{
    /** Where a residential listing's caption sends its photo. */
    private const ROOMS = [
        'Façade' => 'exterior', 'Extérieur' => 'exterior', 'Cour' => 'exterior',
        'Séjour' => 'living', 'Détail des finitions' => 'living',
        'Cuisine' => 'kitchen', 'Chambre' => 'bedroom', 'Salle de bain' => 'bathroom',
        'Entrée' => 'hallway', 'Couloir' => 'hallway', 'Balcon' => 'balcony',
        'Vue depuis la fenêtre' => 'view',
    ];

    /** The outside of each residential type. */
    private const EXTERIORS = [
        'Apartment' => 'exterior-apartment',
        'House' => 'exterior-house',
        'Studio' => 'exterior-small',
        'Room' => 'exterior-small',
    ];

    /** Non-residential types show their own kind of place at every position ("Vue 1", "Vue 2"…). */
    private const WHOLE_TYPE = ['Land' => 'land', 'Commercial' => 'commercial', 'Industrial' => 'industrial'];

    /** @var array<string, array{category: string, width: int, height: int, openverse_id: string, title: string, source: string, photographer: string, photographer_url: string|null, licence: string, licence_url: string}>|null */
    private static ?array $photos = null;

    /**
     * Every pool photo, keyed by pool key (`kitchen-03`).
     *
     * @return array<string, array{category: string, width: int, height: int, openverse_id: string, title: string, source: string, photographer: string, photographer_url: string|null, licence: string, licence_url: string}>
     */
    public static function photos(): array
    {
        return self::$photos ??= json_decode(
            (string) file_get_contents(self::directory().'/manifest.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
    }

    /**
     * Where the committed originals, `manifest.json` and `CREDITS.md` live.
     */
    public static function directory(): string
    {
        return database_path('seeders/demo-photos');
    }

    /**
     * The committed original of one pool photo.
     */
    public static function sourcePath(string $key): string
    {
        return self::directory()."/{$key}.jpg";
    }

    /**
     * The pool photo for one photo slot of one listing.
     *
     * Consecutive positions step by 1 through the category, so a gallery shows
     * every photo of a category before it repeats one. A step sharing a factor
     * with a category's size cycles through only part of it: a step of 3 over
     * the six industrial photos showed two, alternating.
     *
     * @return array{key: string, width: int, height: int}
     */
    public static function pick(string $propertyType, string $caption, int $listing, int $position): array
    {
        $category = self::WHOLE_TYPE[$propertyType] ?? self::roomCategory($propertyType, $caption);

        $keys = array_keys(array_filter(self::photos(), fn (array $photo): bool => $photo['category'] === $category));
        sort($keys);

        if ($keys === []) {
            throw new RuntimeException("The demo photo pool has no {$category} photo.");
        }

        $key = $keys[($listing * 7 + $position) % count($keys)];

        return ['key' => $key, 'width' => self::photos()[$key]['width'], 'height' => self::photos()[$key]['height']];
    }

    /**
     * The category a residential caption names; "exterior" depends on the type.
     */
    private static function roomCategory(string $propertyType, string $caption): string
    {
        $room = self::ROOMS[$caption] ?? throw new RuntimeException("No demo photo category for the caption '{$caption}'.");

        if ($room !== 'exterior') {
            return $room;
        }

        return self::EXTERIORS[$propertyType] ?? throw new RuntimeException("No demo exterior for the type '{$propertyType}'.");
    }
}
