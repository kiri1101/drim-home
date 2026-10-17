<?php

declare(strict_types=1);

/*
 * The demo photo pool (Phase C1, spec §4). Every photo is credited with its
 * creator, source and licence (CC BY and CC BY-SA require it), every credited
 * photo exists, and every file stays small enough for the repository to
 * carry the set.
 */

$directory = dirname(__DIR__, 3).'/database/seeders/demo-photos';

it('credits every photo in the pool, and pools only photos it credits', function () use ($directory): void {
    $files = array_map(fn (string $path): string => basename($path, '.jpg'), glob("{$directory}/*.jpg") ?: []);
    $manifest = json_decode((string) file_get_contents("{$directory}/manifest.json"), true, flags: JSON_THROW_ON_ERROR);
    $credits = (string) file_get_contents("{$directory}/CREDITS.md");
    sort($files);
    $keys = array_keys($manifest);
    sort($keys);

    expect($files)->toBe($keys)->and($files)->not->toBeEmpty();

    foreach ($manifest as $key => $photo) {
        expect($photo['source'])->toStartWith('https://')
            ->and($photo['licence'])->toMatch('/^(CC0|Public Domain Mark|CC BY|CC BY-SA) \d\.\d$/')
            ->and($photo['licence_url'])->toStartWith('https://creativecommons.org/')
            ->and($photo['photographer'])->not->toBe('')
            ->and($credits)->toContain("`{$key}`")
            ->and($credits)->toContain($photo['source']);

        if (str_starts_with($photo['licence'], 'CC BY')) {
            expect($photo['photographer'])->not->toBe('Unknown', "{$key} needs its creator credited");
        }
    }
});

it('keeps every photo within 1,600 px and 200 KB, at the size the manifest states', function () use ($directory): void {
    $manifest = json_decode((string) file_get_contents("{$directory}/manifest.json"), true, flags: JSON_THROW_ON_ERROR);

    foreach ($manifest as $key => $photo) {
        $path = "{$directory}/{$key}.jpg";
        [$width, $height] = getimagesize($path) ?: [0, 0];

        expect([$width, $height])->toBe([$photo['width'], $photo['height']], $key)
            ->and(max($width, $height))->toBeLessThanOrEqual(1600)
            ->and(filesize($path))->toBeLessThanOrEqual(200_000);
    }
});

it('pools no photo whose credited title names a memorial, a killing or a war', function () use ($directory): void {
    // A coarse screen, not a judgement of the pictures: it stops a photo like the
    // Nazi-murder memorial once used as a window view (#208) coming back unnoticed.
    $manifest = json_decode((string) file_get_contents("{$directory}/manifest.json"), true, flags: JSON_THROW_ON_ERROR);

    foreach ($manifest as $key => $photo) {
        expect($photo['title'])->not->toMatch('/memorial|murder|massacre|genocide|nazi|holocaust|\bwar\b|military|army|prison|cemetery|execution/i', $key);
    }
});
