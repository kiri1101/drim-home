<?php

declare(strict_types=1);

namespace App\Services\Listing;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class CatalogueCache
{
    public const LISTINGS = 'listings';

    public const REFERENCE = 'reference';

    private ?array $deferred = null;

    public function remember(string $family, string $name, array $parts, Closure $build): array
    {
        $ttl = (int) config($family === self::REFERENCE ? 'catalogue.cache.reference_ttl' : 'catalogue.cache.ttl');

        if ($ttl <= 0) {
            return $build();
        }

        return Cache::remember($this->key($family, $name, $parts), $ttl, $build);
    }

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

    private function key(string $family, string $name, array $parts): string
    {
        $fingerprint = hash('xxh128', json_encode(self::canonical($parts), JSON_THROW_ON_ERROR));

        return "catalogue:{$family}:v{$this->version($family)}:{$name}:{$fingerprint}";
    }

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
