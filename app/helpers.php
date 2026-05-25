<?php

declare(strict_types=1);

use App\Services\Setting\PlatformSettingService;

if (! function_exists('platform_setting')) {
    /**
     * Read a platform setting: the admin-set DB override when present, otherwise
     * the static config default. Symmetric with Laravel's config() helper —
     * keys mirror config dot-paths (e.g. `subscription.grace_days`).
     */
    function platform_setting(string $key, mixed $default = null): mixed
    {
        return app(PlatformSettingService::class)->get($key, $default);
    }
}
