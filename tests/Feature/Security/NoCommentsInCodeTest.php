<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;

function commentLinesIn(string $code): array
{
    $comments = array_filter(
        token_get_all($code),
        fn (array|string $token): bool => is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true),
    );

    return array_values(array_column($comments, 2));
}

it('finds every kind of PHP comment and ignores lookalikes', function () {
    $code = "<?php\n// one\n# two\n/* three */\n/** four */\n#[Attribute]\n\$url = 'https://example.com';";

    expect(commentLinesIn($code))->toBe([2, 3, 4, 5]);
});

it('keeps comments out of the PHP code', function () {
    $directories = array_map(base_path(...), ['app', 'config', 'database', 'lang', 'routes', 'tests']);
    $files = Finder::create()->files()->name('*.php')->in($directories)
        ->append([base_path('bootstrap/app.php'), base_path('bootstrap/providers.php'), base_path('public/index.php'), base_path('artisan')]);

    $found = [];

    foreach ($files as $file) {
        foreach (commentLinesIn((string) file_get_contents((string) $file)) as $line) {
            $found[] = "{$file}:{$line}";
        }
    }

    expect(iterator_count($files))->toBeGreaterThan(600)
        ->and($found)->toBe([]);
});
