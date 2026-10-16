<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;

/*
 * The cache and the rate limiter run on Redis from Phase C1 (spec §2). These
 * tests use the real store, never the array store: only a store that
 * serializes shows what survives the round trip (serializable_classes=false).
 */

beforeEach(function (): void {
    config(['cache.default' => 'redis']);
    Cache::flush();
});

it('reaches Redis through phpredis, on a database of its own', function (): void {
    expect(extension_loaded('redis'))->toBeTrue()
        ->and(config('database.redis.client'))->toBe('phpredis')
        ->and((string) config('database.redis.cache.database'))->toBe('15')
        ->and((string) config('database.redis.default.database'))->toBe('14');

    Cache::put('probe', ['a' => 1], 60);

    expect(Cache::get('probe'))->toBe(['a' => 1]);
});

it('never brings an object back, which is why the catalogue caches arrays', function (): void {
    Cache::put('probe', new ArrayObject([1]), 60);

    expect(Cache::get('probe'))->toBeInstanceOf(__PHP_Incomplete_Class::class);
});
