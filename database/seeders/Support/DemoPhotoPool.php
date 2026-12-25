<?php

declare(strict_types=1);

namespace Database\Seeders\Support;

use RuntimeException;

final class DemoPhotoPool
{
    private const ROOMS = [
        'Façade' => 'exterior', 'Extérieur' => 'exterior', 'Cour' => 'exterior',
        'Séjour' => 'living', 'Détail des finitions' => 'living',
        'Cuisine' => 'kitchen', 'Chambre' => 'bedroom', 'Salle de bain' => 'bathroom',
        'Entrée' => 'hallway', 'Couloir' => 'hallway', 'Balcon' => 'balcony',
        'Vue depuis la fenêtre' => 'view',
    ];

    private const EXTERIORS = [
        'Apartment' => 'exterior-apartment',
        'House' => 'exterior-house',
        'Studio' => 'exterior-small',
        'Chambre simple' => 'exterior-small',
        'Chambre moderne' => 'exterior-small',
    ];

    private const WHOLE_TYPE = ['Land' => 'land', 'Commercial' => 'commercial', 'Industrial' => 'industrial'];

    private static ?array $photos = null;

    public static function photos(): array
    {
        return self::$photos ??= json_decode(
            (string) file_get_contents(self::directory().'/manifest.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
    }

    public static function directory(): string
    {
        return database_path('seeders/demo-photos');
    }

    public static function sourcePath(string $key): string
    {
        return self::directory()."/{$key}.jpg";
    }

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

    private static function roomCategory(string $propertyType, string $caption): string
    {
        $room = self::ROOMS[$caption] ?? throw new RuntimeException("No demo photo category for the caption '{$caption}'.");

        if ($room !== 'exterior') {
            return $room;
        }

        return self::EXTERIORS[$propertyType] ?? throw new RuntimeException("No demo exterior for the type '{$propertyType}'.");
    }
}
