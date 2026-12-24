<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use App\Services\Country\CountryInferenceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

trait ResolvesGeoFence
{
    protected function resolveGeoFenceCountryId(Request $request, CountryInferenceService $countryInference): ?int
    {
        $user = Auth::guard('sanctum')->user();

        if ($user !== null) {
            if ($user->hasRole('admin')) {
                return null;
            }

            $user->loadMissing('profile');

            return $user->profile?->country_id;
        }

        return $countryInference->inferFromIp($request->ip())?->id;
    }
}
