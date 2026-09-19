<?php

declare(strict_types=1);

namespace App\Services\Setting;

use App\Enums\SettingValueType;
use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Cache;

/**
 * Resolves platform configuration with a DB override layer on top of the static
 * config files. The whole settings table is cached as one array keyed by `key`
 * (reads happen on hot paths — visit booking, feature gating), busted whenever
 * an admin writes an override via {@see flush()}.
 *
 * **The cache holds plain data, never models (#142).** `config/cache.php` sets
 * `serializable_classes => false`, so the production `database` store hands any
 * cached object back as `__PHP_Incomplete_Class`. Caching the rows as Eloquent
 * models made every read after the first throw, and the test suite's `array`
 * store, which never serializes, could not see it.
 */
class PlatformSettingService
{
    /**
     * Versioned because the old key may still hold the pre-#142 model payload:
     * it was cached forever, and reading it back throws. A new key means a
     * deploy never reads a stale entry, with no cache-clearing step to forget.
     */
    public const CACHE_KEY = 'platform_settings.v2';

    /**
     * Effective value for a key: the DB override when set, otherwise the config
     * default (or the provided $default when the config key is absent too).
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $setting = $this->all()[$key] ?? null;

        if ($setting !== null && $setting['value'] !== null) {
            return SettingValueType::from($setting['type'])->cast($setting['value']);
        }

        return config($key, $default);
    }

    /**
     * Every setting's stored override and value type, keyed by `key`. Scalars
     * only, so it survives the cache round trip.
     *
     * @return array<string, array{value: string|null, type: string}>
     */
    public function all(): array
    {
        return Cache::rememberForever(
            self::CACHE_KEY,
            fn (): array => PlatformSetting::query()
                ->orderBy('key')
                ->get()
                ->mapWithKeys(fn (PlatformSetting $setting): array => [
                    $setting->key => ['value' => $setting->value, 'type' => $setting->value_type->value],
                ])
                ->all(),
        );
    }

    /**
     * Drop the cached collection so the next read rebuilds from the database.
     */
    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
