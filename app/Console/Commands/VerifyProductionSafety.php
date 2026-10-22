<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Security\PhpSecurityFloor;
use Dedoc\Scramble\Scramble;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

/**
 * Deployment guard: asserts that nothing which is safe only in development has
 * followed the code into production — dev packages, debug output, placeholder
 * credentials from `.env.example`, or developer origins on the CORS allow-list —
 * that the last migration run did not leave the schema damaged, and that PHP
 * itself has the critical security fixes (#248).
 *
 * Run as part of the deploy pipeline: `php artisan app:verify-production-safety`
 * Returns exit code 1 if any check fails — blocks deployment.
 */
class VerifyProductionSafety extends Command
{
    /** The Reverb secret committed to .env.example — valid for local use only. */
    private const PLACEHOLDER_REVERB_SECRET = 'drim-home-secret';

    protected $signature = 'app:verify-production-safety';

    protected $description = 'Verify production environment safety (no dev packages, debug off, no placeholder secrets or developer CORS origins, a patched PHP)';

    public function handle(PhpSecurityFloor $php): int
    {
        $failed = false;

        // Check 1: Scramble must not be installed in production
        if (class_exists(Scramble::class)) {
            $this->error('[FAIL] dedoc/scramble is installed. Run `composer install --no-dev` for production.');
            $failed = true;
        } else {
            $this->info('[PASS] dedoc/scramble is not installed.');
        }

        // Check 2: APP_DEBUG must be false
        if (config('app.debug')) {
            $this->error('[FAIL] APP_DEBUG is true. Set APP_DEBUG=false in production.');
            $failed = true;
        } else {
            $this->info('[PASS] APP_DEBUG is false.');
        }

        // Check 3: APP_ENV should be production
        if (! app()->environment('production')) {
            $this->warn('[WARN] APP_ENV is "'.app()->environment().'", expected "production".');
        } else {
            $this->info('[PASS] APP_ENV is production.');
        }

        // Check 4: the Reverb secret must not be the value shipped in .env.example
        if ($this->reverbSecretIsUnsafe()) {
            $this->error('[FAIL] REVERB_APP_SECRET is empty or still the .env.example placeholder. Generate a unique secret.');
            $failed = true;
        } else {
            $this->info('[PASS] REVERB_APP_SECRET is set to a non-default value.');
        }

        // Check 5: no developer origins on the credentialed CORS allow-list
        $unsafeOrigins = $this->unsafeCorsOrigins();

        if ($unsafeOrigins !== []) {
            $this->error('[FAIL] CORS allow-list contains non-production origins: '.implode(', ', $unsafeOrigins).'. Set CORS_ALLOWED_ORIGINS to the real frontend origins.');
            $failed = true;
        } else {
            $this->info('[PASS] CORS allow-list contains only production origins.');
        }

        // Check 6: FRONTEND_URL must be exactly one absolute origin
        $frontendUrlProblem = $this->frontendUrlProblem();

        if ($frontendUrlProblem !== null) {
            $this->error('[FAIL] FRONTEND_URL '.$frontendUrlProblem.' Multiple frontend origins belong in CORS_ALLOWED_ORIGINS, which is built for a list.');
            $failed = true;
        } else {
            $this->info('[PASS] FRONTEND_URL is a single absolute origin.');
        }

        // Check 7: no index left behind invalid by a failed concurrent build
        $invalidIndexes = $this->invalidIndexes();

        if ($invalidIndexes === null) {
            $this->warn('[WARN] Could not check for invalid indexes — the database was not reachable.');
        } elseif ($invalidIndexes !== []) {
            $this->error('[FAIL] Invalid indexes present: '.implode(', ', $invalidIndexes).'. A CREATE INDEX CONCURRENTLY failed and left them behind — the planner ignores them but every write still maintains them. Drop each one, then re-run its migration.');
            $failed = true;
        } else {
            $this->info('[PASS] No invalid indexes.');
        }

        // Check 8: no demo media, whose rows share stock-photo files (Phase C1)
        $pooledMedia = $this->pooledMediaCount();

        if ($pooledMedia === null) {
            $this->warn('[WARN] Could not check for demo media — the database was not reachable.');
        } elseif ($pooledMedia > 0) {
            $this->error("[FAIL] Demo media present: {$pooledMedia} media rows share the demo photo pool (pool_key). Demo data has reached this database; remove it before deploying.");
            $failed = true;
        } else {
            $this->info('[PASS] No demo media rows.');
        }

        // Check 9: the rate limiter never shares the evicting cache (#201)
        $limiterProblem = $this->limiterProblem();

        if ($limiterProblem !== null) {
            $this->error("[FAIL] {$limiterProblem}");
            $failed = true;
        } elseif ($this->storeDriver($this->limiterStore()) !== 'redis') {
            $this->info("[PASS] The rate limiter has its own store ('{$this->limiterStore()}'), which nothing evicts.");
        } else {
            $policy = $this->redisSetting($this->storeConnection($this->limiterStore()), 'maxmemory-policy');

            if ($policy === null) {
                $this->warn('[WARN] Could not read the rate limiter\'s Redis eviction policy (CONFIG GET may be disabled). Confirm by hand that its instance uses maxmemory-policy noeviction.');
            } elseif ($policy !== 'noeviction') {
                $this->error("[FAIL] The rate limiter's Redis instance evicts keys (maxmemory-policy {$policy}). Under memory pressure its counters would go, and every limit with them: set maxmemory-policy noeviction on that instance.");
                $failed = true;
            } else {
                $this->info('[PASS] The rate limiter has its own Redis instance, which never evicts.');
            }
        }

        // The cache's instance, by contrast, needs a cap, or distinct searches grow it without bound.
        if ($this->storeDriver((string) config('cache.default')) === 'redis'
            && $this->redisSetting($this->storeConnection((string) config('cache.default')), 'maxmemory') === '0') {
            $this->warn('[WARN] The cache\'s Redis instance has no maxmemory cap: every distinct search adds entries. Set maxmemory with maxmemory-policy allkeys-lru.');
        }

        // Check 10: PHP has the critical security fixes, which only an upgrade brings (#248)
        $phpProblem = $php->problem();

        if ($phpProblem !== null) {
            $this->error("[FAIL] {$phpProblem}");
            $failed = true;
        } else {
            $this->info("[PASS] PHP {$php->running} has the security fixes this guard knows of.");
        }

        if ($failed) {
            $this->newLine();
            $this->error('Production safety checks FAILED. Fix the issues above before deploying.');

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('All production safety checks passed.');

        return self::SUCCESS;
    }

    /**
     * The Reverb secret signs broadcast auth responses. `.env.example` ships a
     * placeholder so local development works out of the box; deployed verbatim
     * that placeholder is a publicly-known signing key (audit SEC-16).
     */
    private function reverbSecretIsUnsafe(): bool
    {
        $secret = (string) config('broadcasting.connections.reverb.secret');

        return $secret === '' || $secret === self::PLACEHOLDER_REVERB_SECRET;
    }

    /**
     * Why this is a deploy-blocking check and not a style preference.
     *
     * Six call sites read `FRONTEND_URL`. `config/cors.php` splits it on commas;
     * the other five concatenate it as a string — the email-verification and
     * email-change redirects, the password-reset link, the OAuth callback URIs,
     * and the payment open-redirect allow-host. So a comma-separated value passes
     * the single check a human would exercise in a browser (CORS) while producing
     * malformed URLs everywhere else, including a reset link that leaves by email
     * and a `parse_url` host that can never match a legitimate return URL.
     *
     * A path component is rejected for the same reason: every caller appends its
     * own (`/auth/reset-password`, `/subscriptions`), so a base path would be
     * silently dropped by some and doubled by none.
     *
     * @return string|null the problem, phrased to follow "FRONTEND_URL", or null when valid
     */
    private function frontendUrlProblem(): ?string
    {
        $value = trim((string) config('app.frontend_url', ''));

        if ($value === '') {
            return 'is not set. Every user-facing redirect and the payment open-redirect guard read it.';
        }

        if (str_contains($value, ',')) {
            return 'contains a comma, so it holds more than one URL. Only the CORS check splits it — the other five callers concatenate it into a malformed URL.';
        }

        $parts = parse_url($value);

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            return 'is not an absolute URL. Expected a scheme and host, e.g. https://app.example.com.';
        }

        if (! in_array(mb_strtolower($parts['scheme']), ['http', 'https'], true)) {
            return 'must use http or https.';
        }

        if (trim($parts['path'] ?? '', '/') !== '') {
            return 'must be an origin with no path — every caller appends its own.';
        }

        if (isset($parts['query']) || isset($parts['fragment'])) {
            return 'must not carry a query string or fragment.';
        }

        return null;
    }

    /**
     * Origins that must never reach a credentialed production CORS allow-list:
     * a wildcard, or anything resolving to a developer machine (audit SEC-15).
     *
     * @return list<string>
     */
    private function unsafeCorsOrigins(): array
    {
        /** @var list<string> $origins */
        $origins = (array) config('cors.allowed_origins', []);

        return array_values(array_filter($origins, function (string $origin): bool {
            if ($origin === '*') {
                return true;
            }

            $host = mb_strtolower((string) (parse_url($origin, PHP_URL_HOST) ?: $origin));

            return in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true)
                || str_ends_with($host, '.localhost');
        }));
    }

    /**
     * Indexes PostgreSQL has marked invalid.
     *
     * `CREATE INDEX CONCURRENTLY` does not clean up after itself: a build that
     * fails — a duplicate row, a cancelled session, a disk hiccup — leaves the
     * index in place with `indisvalid = false`. It is the worst of both states,
     * never used to answer a query but still updated on every insert. Worse, it
     * remains visible to `CREATE INDEX ... IF NOT EXISTS`, so re-running the
     * migration reports success and builds nothing.
     *
     * Every index migration in this project is concurrent by standing rule
     * (#90), so this is the failure mode to watch for after any deploy that
     * migrated.
     *
     * @return list<string>|null the invalid index names, or null if the database could not be reached
     */
    private function invalidIndexes(): ?array
    {
        try {
            $rows = DB::select(
                "SELECT c.relname
                   FROM pg_class c
                   JOIN pg_index i ON i.indexrelid = c.oid
                   JOIN pg_namespace n ON n.oid = c.relnamespace
                  WHERE i.indisvalid = false
                    AND n.nspname NOT IN ('pg_catalog', 'information_schema')
               ORDER BY c.relname"
            );
        } catch (Throwable) {
            return null;
        }

        return array_map(static fn (object $row): string => $row->relname, $rows);
    }

    /**
     * Media rows pointing at the demo photo pool, or null when the database is
     * not reachable.
     */
    private function pooledMediaCount(): ?int
    {
        try {
            return DB::table('media')->whereNotNull('pool_key')->count();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Why the rate limiter is checked at all (#201).
     *
     * Production caps the cache's Redis instance with an eviction policy, or
     * catalogue entries fill it. Eviction applies to the whole instance, not
     * per database, so counters kept beside the cache would be evicted too,
     * and anyone flooding the cache with distinct searches could reset their
     * own limits. Returns why the limiter is unsafe, or null.
     */
    private function limiterProblem(): ?string
    {
        $default = (string) config('cache.default');
        $limiter = $this->limiterStore();

        if ($limiter === $default) {
            return "The rate limiter uses the default cache store ('{$limiter}'). Give it its own store (CACHE_LIMITER_STORE=limiter) on a Redis instance that never evicts.";
        }

        if ($this->storeDriver($limiter) !== 'redis' || $this->storeDriver($default) !== 'redis') {
            return null;
        }

        $own = $this->redisEndpoint($this->storeConnection($limiter));

        return $own === $this->redisEndpoint($this->storeConnection($default))
            ? "The rate limiter shares the cache's Redis instance ({$own}). Eviction applies per instance, not per database: point REDIS_LIMITER_HOST and REDIS_LIMITER_PORT at a second instance."
            : null;
    }

    /** The store the framework's RateLimiter is built on: `cache.limiter`, else the default store. */
    private function limiterStore(): string
    {
        return (string) (config('cache.limiter') ?: config('cache.default'));
    }

    private function storeDriver(string $store): ?string
    {
        return config("cache.stores.{$store}.driver");
    }

    private function storeConnection(string $store): string
    {
        return (string) config("cache.stores.{$store}.connection", 'default');
    }

    /** host:port of a Redis connection, from its URL when it has one; "localhost" is the loopback address. */
    private function redisEndpoint(string $connection): string
    {
        $config = (array) config("database.redis.{$connection}");
        $url = (string) ($config['url'] ?? '');
        $host = $url !== '' ? (string) parse_url($url, PHP_URL_HOST) : (string) ($config['host'] ?? '127.0.0.1');
        $port = $url !== '' ? (parse_url($url, PHP_URL_PORT) ?? 6379) : ($config['port'] ?? 6379);

        return (strtolower($host) === 'localhost' ? '127.0.0.1' : strtolower($host)).':'.$port;
    }

    /**
     * One setting from a Redis instance (CONFIG GET), or null when the instance
     * cannot be reached or refuses the command (some managed services do).
     */
    private function redisSetting(string $connection, string $setting): ?string
    {
        try {
            $reply = Redis::connection($connection)->command('config', ['get', $setting]);
        } catch (Throwable) {
            return null;
        }

        if (! is_array($reply)) {
            return null;
        }

        if (array_key_exists($setting, $reply)) {
            return (string) $reply[$setting];
        }

        return ($reply[0] ?? null) === $setting && isset($reply[1]) ? (string) $reply[1] : null;
    }
}
