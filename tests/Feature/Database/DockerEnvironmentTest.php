<?php

declare(strict_types=1);

use Symfony\Component\Yaml\Yaml;

/**
 * A variable set on a container beats phpunit.xml. If a development container
 * set DB_DATABASE, running the suite in it would wipe the development database.
 *
 * @return list<string>
 */
function variablesPinnedByPhpunit(): array
{
    $configuration = simplexml_load_file(base_path('phpunit.xml'));

    return array_map(strval(...), $configuration->xpath('//php/env/@name'));
}

it('sets no variable on a development container that phpunit.xml pins', function (string $service) {
    $services = Yaml::parseFile(base_path('compose.yaml'))['services'];
    $variables = array_keys($services[$service]['environment']);

    expect($variables)->toContain('DB_HOST')
        ->and(variablesPinnedByPhpunit())->toContain('DB_DATABASE')
        ->and(array_intersect($variables, variablesPinnedByPhpunit()))->toBeEmpty();
})->with(['vendor', 'app', 'queue', 'scheduler', 'reverb']);

it('keeps the test database apart from the development database', function () {
    $services = Yaml::parseFile(base_path('compose.yaml'))['services'];

    expect($services['tests']['environment']['DB_HOST'])->toBe('postgres-test')
        ->and($services['postgres-test'])->not->toHaveKey('volumes')
        ->and($services['tests']['networks'])->not->toContain(...$services['postgres']['networks']);
});
