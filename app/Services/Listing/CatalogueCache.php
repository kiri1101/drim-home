<?php

declare(strict_types=1);

namespace App\Services\Listing;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The public catalogue's cache (Phase C1, spec §2).
 *
 * ## Version keys, not deletion
 *
 * Every entry's key carries its family's version. Emptying a family is one
 * increment: the old entries become unreachable and expire on their own. A
 * write cannot delete entries one by one, because it cannot know every key it
 * affects, such as every filter combination a listing appears in.
 *
 * ## Families
 *
 * - `listings`: the feed, the map, single listings and the location tree, whose
 *   counts move with every listing. Short-lived (`catalogue.cache.ttl`).
 * - `reference`: property types and amenities. Long-lived
 *   (`catalogue.cache.reference_ttl`).
 *
 * ## Invariants
 *
 * - Values are plain arrays, never models or resources: `serializable_classes`
 *   is false, so an object would come back as an incomplete class.
 * - Payloads carry no viewer state, so one entry serves every caller. The
 *   fenced country is part of the key wherever the payload depends on it.
 * - A bump waits for the transaction to commit. Otherwise a request arriving in
 *   between would rebuild the entry from the old rows and keep it for the whole
 *   lifetime.
 */
class CatalogueCache
{
    public const LISTINGS = 'listings';

    public const REFERENCE = 'reference';

    /**
     * Families whose bumps {@see self::batch()} is holding back, or null outside a batch.
     *
     * @var array<string, true>|null
     */
    private ?array $deferred = null;

    /**
     * The cached payload, or a fresh one, built and kept.
     *
     * @param  self::LISTINGS|self::REFERENCE  $family
     * @param  array<string, mixed>  $parts  everything the payload depends on
     * @param  Closure(): array<array-key, mixed>  $build
     * @return array<array-key, mixed>
     */
    public function remember(string $family, string $name, array $parts, Closure $build): array
    {
        $ttl = (int) config($family === self::REFERENCE ? 'catalogue.cache.reference_ttl' : 'catalogue.cache.ttl');

        if ($ttl <= 0) {
            return $build();
        }

        return Cache::remember($this->key($family, $name, $parts), $ttl, $build);
    }

    /**
     * Empty a family once the current transaction commits, or at once outside one.
     *
     * Fails soft. The cache only exists for speed, and a bump runs in the middle
     * of writes that must finish: a suspension still has to take the agent's
     * photos down (#113) and write its audit row, and a later after-commit
     * callback (a queued job, a notification) must not be dropped. A missed bump
     * leaves entries stale for at most their lifetime; the error is reported.
     *
     * @param  self::LISTINGS|self::REFERENCE  $family
     */
    public function bump(string $family): void
    {
        if ($this->deferred !== null) {
            $this->deferred[$family] = true;

            return;
        }

        DB::afterCommit(function () use ($family): void {
            try {
                $this->version($family);
                Cache::increment($this->versionKey($family));
            } catch (Throwable $failure) {
                report($failure);
            }
        });
    }

    /**
     * Run bulk work with one bump per family at the end, not one per row.
     *
     * The demo seed creates tens of thousands of rows. A bump per row would be
     * a Redis round trip each, for entries nobody can have cached yet.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function batch(Closure $work): mixed
    {
        if ($this->deferred !== null) {
            return $work();
        }

        $this->deferred = [];

        try {
            return $work();
        } finally {
            $families = array_keys($this->deferred);
            $this->deferred = null;

            foreach ($families as $family) {
                $this->bump($family);
            }
        }
    }

    /**
     * The family's current version.
     *
     * Seeded from the clock rather than from 0. If Redis ever drops the key
     * (eviction, a manual delete), counting again from 0 could land on a
     * version whose entries are still alive.
     *
     * @param  self::LISTINGS|self::REFERENCE  $family
     */
    public function version(string $family): int
    {
        $key = $this->versionKey($family);
        $version = Cache::get($key);

        if ($version === null) {
            Cache::add($key, (int) floor(microtime(true) * 1000));
            $version = Cache::get($key);
        }

        return (int) $version;
    }

    /**
     * @param  array<string, mixed>  $parts
     */
    private function key(string $family, string $name, array $parts): string
    {
        $fingerprint = hash('xxh128', json_encode(self::canonical($parts), JSON_THROW_ON_ERROR));

        return "catalogue:{$family}:v{$this->version($family)}:{$name}:{$fingerprint}";
    }

    /**
     * One request in a single spelling: keys sorted at every level, lists
     * sorted and de-duplicated. So `?a=1&b=2` and `?b=2&a=1` share an entry,
     * and so do two orders of the same amenities, which the service resolves
     * to a set anyway.
     *
     * @param  array<array-key, mixed>  $parts
     * @return array<array-key, mixed>
     */
    private static function canonical(array $parts): array
    {
        if (array_is_list($parts)) {
            $parts = array_values(array_unique($parts, SORT_REGULAR));
            sort($parts);

            return $parts;
        }

        ksort($parts);

        return array_map(
            static fn (mixed $value): mixed => is_array($value) ? self::canonical($value) : $value,
            $parts,
        );
    }

    private function versionKey(string $family): string
    {
        return "catalogue:{$family}:version";
    }
}
