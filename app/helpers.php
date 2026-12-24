<?php

declare(strict_types=1);

use App\Services\Setting\PlatformSettingService;

if (! function_exists('platform_setting')) {
    function platform_setting(string $key, mixed $default = null): mixed
    {
        return app(PlatformSettingService::class)->get($key, $default);
    }
}
