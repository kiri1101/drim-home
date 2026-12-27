<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\AgreementDocument;
use App\Services\Retention\RetentionPeriods;
use App\Services\Security\PhpSecurityFloor;
use App\Services\Security\StorageSafety;
use Dedoc\Scramble\Scramble;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

class VerifyProductionSafety extends Command
{
    private const PLACEHOLDER_REVERB_SECRET = 'drim-home-secret';

    protected $signature = 'app:verify-production-safety';

    protected $description = 'Verify production environment safety (no dev packages, debug off, no placeholder secrets or developer CORS origins, files in the right buckets, final texts to agree to, expired data erased, a patched PHP)';

    public function handle(PhpSecurityFloor $php, StorageSafety $storage, RetentionPeriods $periods): int
    {
        $failed = false;

        if (class_exists(Scramble::class)) {
            $this->error('[FAIL] dedoc/scramble is installed. Run `composer install --no-dev` for production.');
            $failed = true;
        } else {
            $this->info('[PASS] dedoc/scramble is not installed.');
        }

        if (config('app.debug')) {
            $this->error('[FAIL] APP_DEBUG is true. Set APP_DEBUG=false in production.');
            $failed = true;
        } else {
            $this->info('[PASS] APP_DEBUG is false.');
        }

        if (! app()->environment('production')) {
            $this->warn('[WARN] APP_ENV is "'.app()->environment().'", expected "production".');
        } else {
            $this->info('[PASS] APP_ENV is production.');
        }

        if ($this->reverbSecretIsUnsafe()) {
            $this->error('[FAIL] REVERB_APP_SECRET is empty or still the .env.example placeholder. Generate a unique secret.');
            $failed = true;
        } else {
            $this->info('[PASS] REVERB_APP_SECRET is set to a non-default value.');
        }

        $unsafeOrigins = $this->unsafeCorsOrigins();

        if ($unsafeOrigins !== []) {
            $this->error('[FAIL] CORS allow-list contains non-production origins: '.implode(', ', $unsafeOrigins).'. Set CORS_ALLOWED_ORIGINS to the real frontend origins.');
            $failed = true;
        } else {
            $this->info('[PASS] CORS allow-list contains only production origins.');
        }

        $frontendUrlProblem = $this->frontendUrlProblem();

        if ($frontendUrlProblem !== null) {
            $this->error('[FAIL] FRONTEND_URL '.$frontendUrlProblem.' Multiple frontend origins belong in CORS_ALLOWED_ORIGINS, which is built for a list.');
            $failed = true;
        } else {
            $this->info('[PASS] FRONTEND_URL is a single absolute origin.');
        }

        $invalidIndexes = $this->invalidIndexes();

        if ($invalidIndexes === null) {
            $this->warn('[WARN] Could not check for invalid indexes — the database was not reachable.');
        } elseif ($invalidIndexes !== []) {
            $this->error('[FAIL] Invalid indexes present: '.implode(', ', $invalidIndexes).'. A CREATE INDEX CONCURRENTLY failed and left them behind — the planner ignores them but every write still maintains them. Drop each one, then re-run its migration.');
            $failed = true;
        } else {
            $this->info('[PASS] No invalid indexes.');
        }

        $pooledMedia = $this->pooledMediaCount();

        if ($pooledMedia === null) {
            $this->warn('[WARN] Could not check for demo media — the database was not reachable.');
        } elseif ($pooledMedia > 0) {
            $this->error("[FAIL] Demo media present: {$pooledMedia} media rows share the demo photo pool (pool_key). Demo data has reached this database; remove it before deploying.");
            $failed = true;
        } else {
            $this->info('[PASS] No demo media rows.');
        }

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

        if ($this->storeDriver((string) config('cache.default')) === 'redis'
            && $this->redisSetting($this->storeConnection((string) config('cache.default')), 'maxmemory') === '0') {
            $this->warn('[WARN] The cache\'s Redis instance has no maxmemory cap: every distinct search adds entries. Set maxmemory with maxmemory-policy allkeys-lru.');
        }

        if (! $this->queueRunsInTheBackground()) {
            $this->error('[FAIL] QUEUE_CONNECTION does not hand jobs to a worker once the change is saved. People would wait, failed jobs would not run again, or a job could start too early: use database.');
            $failed = true;
        } else {
            $this->info('[PASS] Jobs go to a queue worker.');
        }

        $storageProblems = $storage->problems();

        foreach ($storageProblems as $storageProblem) {
            $this->error("[FAIL] {$storageProblem}");
            $failed = true;
        }

        if ($storageProblems === []) {
            $this->info('[PASS] Files go to separate buckets, and only the photo sizes are public.');
        }

        $agreementProblems = $this->agreementProblems();

        foreach ($agreementProblems as $agreementProblem) {
            $this->error("[FAIL] {$agreementProblem}");
            $failed = true;
        }

        if ($agreementProblems === []) {
            $this->info('[PASS] People agree to final texts before using their account.');
        }

        $invalidPeriods = $periods->invalid();

        if (! config('retention.enabled') || $invalidPeriods !== []) {
            $this->error('[FAIL] Expired data is not erased. Set RETENTION_ENABLED=true and give each period at least one day'.($invalidPeriods === [] ? '.' : ': '.implode(', ', $invalidPeriods).'.'));
            $failed = true;
        } else {
            $this->info('[PASS] Data is erased when its retention period is over.');
        }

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

    private function agreementProblems(): array
    {
        $problems = config('agreements.required')
            ? []
            : ['AGREEMENTS_REQUIRED is off: people could sign up without agreeing to anything. Set it to true.'];

        foreach (AgreementDocument::cases() as $document) {
            if (! $document->hasUsableVersion()) {
                $problems[] = "The text \"{$document->value}\" needs a version of 1 to ".AgreementDocument::MAX_VERSION_LENGTH.' characters, with no space at either end. Nobody could agree to it.';
            } elseif ($document->isProvisional()) {
                $problems[] = "The text \"{$document->value}\" is provisional. Publish the final text and set its version.";
            }
        }

        return $problems;
    }

    private function queueRunsInTheBackground(): bool
    {
        $connection = config('queue.connections.'.config('queue.default'));

        return in_array($connection['driver'] ?? null, ['database', 'redis', 'sqs', 'beanstalkd'], true)
            && ($connection['after_commit'] ?? false) === true;
    }

    private function reverbSecretIsUnsafe(): bool
    {
        $secret = (string) config('broadcasting.connections.reverb.secret');

        return $secret === '' || $secret === self::PLACEHOLDER_REVERB_SECRET;
    }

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

    private function unsafeCorsOrigins(): array
    {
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

    private function pooledMediaCount(): ?int
    {
        try {
            return DB::table('media')->whereNotNull('pool_key')->count();
        } catch (Throwable) {
            return null;
        }
    }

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

    private function redisEndpoint(string $connection): string
    {
        $config = (array) config("database.redis.{$connection}");
        $url = (string) ($config['url'] ?? '');
        $host = $url !== '' ? (string) parse_url($url, PHP_URL_HOST) : (string) ($config['host'] ?? '127.0.0.1');
        $port = $url !== '' ? (parse_url($url, PHP_URL_PORT) ?? 6379) : ($config['port'] ?? 6379);

        return (strtolower($host) === 'localhost' ? '127.0.0.1' : strtolower($host)).':'.$port;
    }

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
