<?php

declare(strict_types=1);

namespace App\Services\Setting;

use App\Models\PlatformSetting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Resolves platform configuration with a DB override layer on top of the static
 * config files. The whole settings table is cached as one collection keyed by
 * `key` (reads happen on hot paths — visit booking, feature gating), busted
 * whenever an admin writes an override via {@see flush()}.
 */
class PlatformSettingService
{
    public const CACHE_KEY = 'platform_settings';

    /**
     * Effective value for a key: the DB override when set, otherwise the config
     * default (or the provided $default when the config key is absent too).
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $setting = $this->all()->get($key);

        if ($setting !== null && $setting->value !== null) {
            return $setting->value_type->cast($setting->value);
        }

        return config($key, $default);
    }

    /**
     * All settings rows, keyed by `key`, cached for the process/request.
     *
     * @return Collection<string, PlatformSetting>
     */
    public function all(): Collection
    {
        return Cache::rememberForever(
            self::CACHE_KEY,
            fn (): Collection => PlatformSetting::query()->orderBy('key')->get()->keyBy('key'),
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
