<?php

declare(strict_types=1);

namespace App\Services\Auth;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

class TrustedDevice
{
    public static function idFrom(Request $request): ?string
    {
        $device = $request->header('X-Device-Id');

        if ($request->isFromTrustedProxy() && is_string($device) && Str::isUuid($device)) {
            return Str::lower($device);
        }

        return null;
    }
}
