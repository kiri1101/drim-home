<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Redis;

/*
 * #201: the rate limiter must never share the evicting cache. Eviction is per
 * Redis instance, so if the limiter's counters lived beside the catalogue
 * cache, anyone could flood the cache with distinct searches, push their own
 * counters out and reset their limits. The limiter gets its own store and its
 * own non-evicting instance; the deploy guard refuses anything else.
 *
 * phpunit.xml keeps the suite's counters in the array store (CACHE_LIMITER_STORE),
 * so the shipped default is read from the config file itself. The deploy guard
 * exits non-zero in this suite whatever happens (Scramble is installed), so each
 * test pins its own line.
 */

/** A Redis connection whose CONFIG GET answers like an instance configured with $settings. */
function redisConfiguredWith(array $settings): object
{
    return new class($settings)
    {
        public function __construct(private array $settings) {}

        public function command(string $method, array $parameters = []): array
        {
            $key = $parameters[1] ?? '';

            return array_key_exists($key, $this->settings) ? [$key => $this->settings[$key]] : [];
        }
    };
}

/** Points Redis::connection() at fakes, by connection name; a missing name throws, like an unreachable instance. */
function fakeRedisConnections(array $connections): void
{
    Redis::shouldReceive('connection')->andReturnUsing(
        fn (?string $name = null) => $connections[$name] ?? throw new RuntimeException("Connection refused ({$name})"),
    );
}

/** The default store on Redis, the limiter on its own connection to another instance. */
function limiterOnItsOwnInstance(): void
{
    config([
        'cache.default' => 'redis',
        'cache.limiter' => 'limiter',
        'database.redis.cache.host' => '127.0.0.1',
        'database.redis.cache.port' => '6379',
        'database.redis.limiter.host' => '127.0.0.1',
        'database.redis.limiter.port' => '6380',
    ]);
}

it('ships the rate limiter on its own Redis store and database, not the cache\'s', function (): void {
    $before = getenv('CACHE_LIMITER_STORE');
    putenv('CACHE_LIMITER_STORE');
    unset($_ENV['CACHE_LIMITER_STORE'], $_SERVER['CACHE_LIMITER_STORE']);

    try {
        $cache = require config_path('cache.php');
        $database = require config_path('database.php');
    } finally {
        putenv("CACHE_LIMITER_STORE={$before}");
        $_ENV['CACHE_LIMITER_STORE'] = $_SERVER['CACHE_LIMITER_STORE'] = $before;
    }

    expect($cache['limiter'])->toBe('limiter')
        ->and($cache['stores']['limiter']['driver'])->toBe('redis')
        ->and($cache['stores']['limiter']['connection'])->toBe('limiter')
        ->and($database['redis']['limiter']['database'])->not->toBe($database['redis']['cache']['database']);
});

it('fails when the rate limiter uses the default cache store', function (): void {
    config(['cache.default' => 'redis', 'cache.limiter' => 'redis']);

    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain('[FAIL] The rate limiter uses the default cache store')
        ->assertFailed();
});

it('fails when the rate limiter shares the cache\'s Redis instance, whatever its database', function (): void {
    config([
        'cache.default' => 'redis',
        'cache.limiter' => 'limiter',
        'database.redis.cache.port' => '6379',
        'database.redis.limiter.port' => '6379',
    ]);

    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain('[FAIL] The rate limiter shares the cache\'s Redis instance')
        ->assertFailed();
});

it('fails when the rate limiter\'s own instance evicts keys', function (): void {
    limiterOnItsOwnInstance();
    fakeRedisConnections([
        'limiter' => redisConfiguredWith(['maxmemory-policy' => 'allkeys-lru']),
        'cache' => redisConfiguredWith(['maxmemory' => '268435456']),
    ]);

    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain('[FAIL] The rate limiter\'s Redis instance evicts keys (maxmemory-policy allkeys-lru)')
        ->assertFailed();
});

it('passes when the rate limiter has its own instance that never evicts', function (): void {
    limiterOnItsOwnInstance();
    fakeRedisConnections([
        'limiter' => redisConfiguredWith(['maxmemory-policy' => 'noeviction']),
        'cache' => redisConfiguredWith(['maxmemory' => '268435456']),
    ]);

    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain('[PASS] The rate limiter has its own Redis instance, which never evicts.')
        ->doesntExpectOutputToContain('maxmemory cap');
});

it('warns when it cannot read the rate limiter instance\'s eviction policy', function (): void {
    limiterOnItsOwnInstance();
    fakeRedisConnections(['cache' => redisConfiguredWith(['maxmemory' => '268435456'])]);

    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain('[WARN] Could not read the rate limiter\'s Redis eviction policy');
});

it('warns when the cache\'s Redis instance has no memory cap', function (): void {
    limiterOnItsOwnInstance();
    fakeRedisConnections([
        'limiter' => redisConfiguredWith(['maxmemory-policy' => 'noeviction']),
        'cache' => redisConfiguredWith(['maxmemory' => '0']),
    ]);

    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain('[WARN] The cache\'s Redis instance has no maxmemory cap');
});
