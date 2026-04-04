<?php

use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Auth\SocialAuthController;
use App\Http\Controllers\Api\V1\Onboarding\RenterSituationController;
use App\Http\Controllers\Api\V1\Onboarding\SearchPreferenceController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', fn (Request $request) => $request->user())->middleware('auth:sanctum');

Route::get('/timezone', fn () => response()->json([
    'timezones' => timezone_identifiers_list(),
]));

/*
|--------------------------------------------------------------------------
| API V1 Routes
|--------------------------------------------------------------------------
*/
Route::prefix('v1')->group(function () {

    // Auth routes (public)
    Route::prefix('auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register']);
        Route::post('/login', [AuthController::class, 'login']);
        Route::get('/social/{provider}/redirect', [SocialAuthController::class, 'redirect']);
        Route::get('/social/{provider}/callback', [SocialAuthController::class, 'callback']);
    });

    // Auth routes (authenticated)
    Route::middleware('auth:sanctum')->group(function () {
        Route::prefix('auth')->group(function () {
            Route::post('/logout', [AuthController::class, 'logout']);
            Route::get('/me', [AuthController::class, 'me']);
        });

        // Onboarding
        Route::prefix('onboarding')->group(function () {
            Route::get('/situation', [RenterSituationController::class, 'show']);
            Route::post('/situation', [RenterSituationController::class, 'store']);
            Route::put('/situation', [RenterSituationController::class, 'update']);
            Route::post('/situation/complete', [RenterSituationController::class, 'complete']);

            Route::apiResource('search-preferences', SearchPreferenceController::class);
        });
    });

});
