<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Events\Auth\LoginFromNewDevice;
use App\Models\User;

class AccessTokenIssuer
{
    public function issue(User $user, ?string $deviceName, ?string $userAgent, ?string $deviceId, bool $detectNewDevice = false): string
    {
        $name = $this->resolveDeviceName($deviceName, $userAgent);

        $sameDevice = $deviceId !== null
            ? ['device_id' => $deviceId]
            : ['device_id' => null, 'name' => $name];

        $isKnownDevice = $user->tokens()->where($sameDevice)->delete() > 0;

        $token = $user->createToken($name, ['*']);
        $token->accessToken->forceFill(['device_id' => $deviceId])->save();

        if ($detectNewDevice && ! $isKnownDevice) {
            LoginFromNewDevice::dispatch($user, $name);
        }

        return $token->plainTextToken;
    }

    private function resolveDeviceName(?string $deviceName, ?string $userAgent): string
    {
        $candidate = trim($deviceName ?? '');

        if ($candidate === '') {
            $candidate = trim($userAgent ?? '');
        }

        if ($candidate === '') {
            $candidate = 'unknown-device';
        }

        return mb_substr($candidate, 0, 255);
    }
}
