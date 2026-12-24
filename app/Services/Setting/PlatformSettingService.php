<?php

declare(strict_types=1);

namespace App\Services\Setting;

use App\Enums\SettingValueType;
use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Cache;

class PlatformSettingService
{
    public const CACHE_KEY = 'platform_settings.v2';

    public function get(string $key, mixed $default = null): mixed
    {
        $setting = $this->all()[$key] ?? null;

        if ($setting !== null && $setting['value'] !== null) {
            return SettingValueType::from($setting['type'])->cast($setting['value']);
        }

        return config($key, $default);
    }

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

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
