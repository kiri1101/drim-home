<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use App\Services\Country\CountryInferenceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Which country a public listing query is scoped to.
 *
 * Shared by every endpoint that returns a *list* of listings, so the rule is
 * written once: browsing (`GET /listings`, the map) and an agent's public
 * listings (#134) must scope identically, or the agent profile becomes a way
 * around the fence.
 *
 * Single-listing reads deliberately skip it, so a share link works across
 * countries; cross-country booking is refused at the service layer instead.
 */
trait ResolvesGeoFence
{
    /**
     * Tier 1 — admin: null (no fence, every country).
     * Tier 2 — authenticated non-admin: their profile's country.
     * Tier 3 — guest: inferred from the request IP, or null when the IP can't
     *          be resolved (no .mmdb, private IP, unknown range).
     */
    protected function resolveGeoFenceCountryId(Request $request, CountryInferenceService $countryInference): ?int
    {
        // Routes are public, so $request->user() is null even when a valid
        // bearer token is sent. Resolve the sanctum guard explicitly so
        // authenticated browsers still get the auth-tier geo-fence applied.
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
