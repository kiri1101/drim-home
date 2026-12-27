<?php

use App\Http\Controllers\Api\V1\Admin\AdminAgentPublishingController;
use App\Http\Controllers\Api\V1\Admin\AdminCampaignController;
use App\Http\Controllers\Api\V1\Admin\AdminGrantController;
use App\Http\Controllers\Api\V1\Admin\AdminMetricsController;
use App\Http\Controllers\Api\V1\Admin\AdminNotificationTypeController;
use App\Http\Controllers\Api\V1\Admin\AdminPlanController;
use App\Http\Controllers\Api\V1\Admin\AdminPlatformSettingController;
use App\Http\Controllers\Api\V1\Admin\AdminPromotionController;
use App\Http\Controllers\Api\V1\Admin\AdminTwoFactorController;
use App\Http\Controllers\Api\V1\Admin\AdminUserController;
use App\Http\Controllers\Api\V1\Admin\AuditLogController;
use App\Http\Controllers\Api\V1\Agent\PublicAgentController;
use App\Http\Controllers\Api\V1\Agreement\AgreementController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Auth\EmailChangeController;
use App\Http\Controllers\Api\V1\Auth\EmailVerificationController;
use App\Http\Controllers\Api\V1\Auth\PasswordController;
use App\Http\Controllers\Api\V1\Auth\SessionController;
use App\Http\Controllers\Api\V1\Auth\SocialAuthController;
use App\Http\Controllers\Api\V1\Auth\TwoFactorController;
use App\Http\Controllers\Api\V1\Chat\ConversationController;
use App\Http\Controllers\Api\V1\Chat\MessageController;
use App\Http\Controllers\Api\V1\Listing\AmenityController;
use App\Http\Controllers\Api\V1\Listing\ListingController;
use App\Http\Controllers\Api\V1\Listing\LocationController;
use App\Http\Controllers\Api\V1\Listing\MediaController;
use App\Http\Controllers\Api\V1\Listing\PropertyController;
use App\Http\Controllers\Api\V1\Listing\PropertyTypeController;
use App\Http\Controllers\Api\V1\Listing\SavedListingController;
use App\Http\Controllers\Api\V1\Notification\NotificationController;
use App\Http\Controllers\Api\V1\Notification\NotificationPreferenceController;
use App\Http\Controllers\Api\V1\Notification\PushSubscriptionController;
use App\Http\Controllers\Api\V1\Onboarding\RenterSituationController;
use App\Http\Controllers\Api\V1\Onboarding\SearchPreferenceController;
use App\Http\Controllers\Api\V1\Payment\PaymentWebhookController;
use App\Http\Controllers\Api\V1\Profile\ProfileController;
use App\Http\Controllers\Api\V1\Report\ReportController;
use App\Http\Controllers\Api\V1\Review\ReviewController;
use App\Http\Controllers\Api\V1\Review\TrustScoreController;
use App\Http\Controllers\Api\V1\Subscription\PlanController;
use App\Http\Controllers\Api\V1\Subscription\SubscriptionController;
use App\Http\Controllers\Api\V1\Verification\VerificationController;
use App\Http\Controllers\Api\V1\Visit\VisitController;
use App\Http\Resources\V1\UserResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', fn (Request $request) => new UserResource($request->user()->load(['roles', 'profile'])))->middleware('auth:sanctum');

Route::get('/timezone', fn () => response()->json([
    'timezones' => timezone_identifiers_list(),
]));

Route::prefix('v1')->group(function () {

    Route::prefix('auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register');
        Route::post('/register/agent', [AuthController::class, 'registerAgent'])->middleware('throttle:register');
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

        Route::post('/password/forgot', [PasswordController::class, 'forgot'])->middleware('throttle:password-reset');
        Route::post('/password/reset', [PasswordController::class, 'reset'])->middleware('throttle:password-reset');

        Route::get('/social/{provider}/redirect', [SocialAuthController::class, 'redirect'])->middleware('throttle:social');
        Route::post('/social/{provider}/callback', [SocialAuthController::class, 'callback'])->middleware('throttle:social');

        Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
            ->middleware('throttle:emailed-link')
            ->name('api.v1.auth.email.verify');

        Route::get('/email/change/confirm/{id}/{hash}', [EmailChangeController::class, 'confirm'])
            ->middleware('throttle:emailed-link')
            ->name('api.v1.auth.email.change.confirm');

        Route::get('/email/change/cancel/{id}/{hash}', [EmailChangeController::class, 'cancel'])
            ->middleware('throttle:emailed-link')
            ->name('api.v1.auth.email.change.cancel');
    });

    Route::post('/payments/webhook', [PaymentWebhookController::class, 'handle'])
        ->middleware('throttle:webhook')
        ->name('api.v1.payments.webhook');

    Route::middleware('throttle:public')->group(function () {
        Route::get('/property-types', [PropertyTypeController::class, 'index']);
        Route::get('/amenities', [AmenityController::class, 'index']);
        Route::get('/locations/tree', [LocationController::class, 'tree']);
        Route::get('/locations', [LocationController::class, 'index']);
        Route::get('/locations/{location}', [LocationController::class, 'show']);

        Route::get('/plans', [PlanController::class, 'index']);

        Route::get('/agreements', [AgreementController::class, 'documents']);

        Route::get('/listings/map', [ListingController::class, 'map']);
        Route::get('/listings', [ListingController::class, 'index']);
        Route::get('/listings/{listing}', [ListingController::class, 'show']);

        Route::get('/agents/{user}', [PublicAgentController::class, 'show']);
        Route::get('/agents/{user}/listings', [PublicAgentController::class, 'listings']);
        Route::get('/agents/{user}/reviews', [ReviewController::class, 'agentReviews']);
        Route::get('/trust-scores/{user}', [TrustScoreController::class, 'show']);
    });

    Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->prefix('auth')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);

        Route::get('/agreements', [AgreementController::class, 'index']);
        Route::post('/agreements', [AgreementController::class, 'store']);
        Route::delete('/agreements/{document}', [AgreementController::class, 'destroy']);

        Route::get('/sessions', [SessionController::class, 'index']);
        Route::delete('/sessions/{id}', [SessionController::class, 'destroy'])->whereNumber('id');
        Route::post('/logout-everywhere', [SessionController::class, 'logoutEverywhere']);

        Route::post('/email/resend', [EmailVerificationController::class, 'resend'])
            ->middleware('throttle:sensitive');

        Route::post('/email/change', [EmailChangeController::class, 'request'])
            ->middleware(['agreements:once-verified', 'throttle:sensitive']);

        Route::post('/password/set', [PasswordController::class, 'set'])
            ->middleware(['agreements', 'throttle:sensitive']);
    });

    Route::middleware(['auth:sanctum', 'active', 'throttle:api', 'verified.email', 'agreements'])->group(function () {
        Route::prefix('auth/two-factor')->middleware('role:admin')->group(function () {
            Route::get('/', [TwoFactorController::class, 'show']);
            Route::post('/', [TwoFactorController::class, 'store'])->middleware('throttle:sensitive');
            Route::post('/confirm', [TwoFactorController::class, 'confirm'])->middleware('throttle:two-factor');
            Route::post('/challenge', [TwoFactorController::class, 'challenge'])->middleware('throttle:two-factor');
        });

        Route::get('/profile', [ProfileController::class, 'show']);
        Route::patch('/profile', [ProfileController::class, 'update']);
        Route::post('/profile/avatar', [ProfileController::class, 'storeAvatar']);
        Route::delete('/profile/avatar', [ProfileController::class, 'destroyAvatar']);

        Route::prefix('onboarding')->group(function () {
            Route::get('/situation', [RenterSituationController::class, 'show']);
            Route::post('/situation', [RenterSituationController::class, 'store']);
            Route::put('/situation', [RenterSituationController::class, 'update']);
            Route::post('/situation/complete', [RenterSituationController::class, 'complete']);

            Route::apiResource('search-preferences', SearchPreferenceController::class);
        });

        Route::middleware('role:agent')->group(function () {
            Route::apiResource('properties', PropertyController::class);

            Route::get('/my-listings', [ListingController::class, 'myListings']);
            Route::put('/my-listings/kept', [ListingController::class, 'keep']);
            Route::get('/my-listings/{listing}', [ListingController::class, 'myListing']);
            Route::post('/listings', [ListingController::class, 'store']);
            Route::put('/listings/{listing}', [ListingController::class, 'update']);
            Route::post('/listings/{listing}/publish', [ListingController::class, 'publish'])
                ->middleware('agent.approved');
            Route::post('/listings/{listing}/conclude', [ListingController::class, 'conclude']);
            Route::post('/listings/{listing}/archive', [ListingController::class, 'archive']);
            Route::delete('/listings/{listing}', [ListingController::class, 'destroy']);

            Route::get('/properties/{property}/media', [MediaController::class, 'index']);
            Route::post('/properties/{property}/media', [MediaController::class, 'store']);
            Route::get('/media/{medium}/preview', [MediaController::class, 'preview'])
                ->withoutMiddleware('throttle:api')
                ->middleware('throttle:own-media');
            Route::post('/media/{medium}/primary', [MediaController::class, 'setPrimary']);
            Route::delete('/media/{medium}', [MediaController::class, 'destroy']);
        });

        Route::get('/saved-listings', [SavedListingController::class, 'index']);
        Route::post('/saved-listings/{listing}', [SavedListingController::class, 'store']);
        Route::delete('/saved-listings/{listing}', [SavedListingController::class, 'destroy']);

        Route::post('/reports', [ReportController::class, 'store'])->middleware('throttle:sensitive');

        Route::post('/reviews', [ReviewController::class, 'store'])->middleware('verified.id');
        Route::get('/reviews/{review}', [ReviewController::class, 'show']);

        Route::prefix('visits')->group(function () {
            Route::get('/', [VisitController::class, 'index']);
            Route::post('/', [VisitController::class, 'store'])->middleware('verified.id');
            Route::get('/{visit}', [VisitController::class, 'show']);
            Route::post('/{visit}/accept', [VisitController::class, 'accept']);
            Route::post('/{visit}/confirm', [VisitController::class, 'confirm']);
            Route::post('/{visit}/cancel', [VisitController::class, 'cancel']);
            Route::post('/{visit}/dispute', [VisitController::class, 'dispute']);
        });

        Route::prefix('conversations')->group(function () {
            Route::get('/', [ConversationController::class, 'index']);
            Route::post('/', [ConversationController::class, 'store']);
            Route::get('/{conversation}', [ConversationController::class, 'show']);
            Route::patch('/{conversation}/read', [ConversationController::class, 'markRead']);
            Route::post('/{conversation}/typing', [ConversationController::class, 'typing']);
            Route::get('/{conversation}/messages', [MessageController::class, 'index']);
            Route::post('/{conversation}/messages', [MessageController::class, 'store']);
        });

        Route::prefix('messages')->group(function () {
            Route::patch('/{message}', [MessageController::class, 'update']);
            Route::delete('/{message}', [MessageController::class, 'destroy']);
            Route::get('/{message}/download', [MessageController::class, 'download'])->name('api.v1.messages.download');
        });

        Route::prefix('subscriptions')->group(function () {
            Route::get('/current', [SubscriptionController::class, 'current']);
            Route::post('/{plan:uuid}/subscribe', [SubscriptionController::class, 'subscribe']);
        });

        Route::prefix('notifications')->group(function () {
            Route::get('/', [NotificationController::class, 'index']);
            Route::post('/read-all', [NotificationController::class, 'readAll']);
            Route::post('/{notification}/read', [NotificationController::class, 'read']);
        });

        Route::prefix('push-subscriptions')->group(function () {
            Route::post('/', [PushSubscriptionController::class, 'store']);
            Route::delete('/', [PushSubscriptionController::class, 'destroy']);
        });

        Route::prefix('notification-preferences')->group(function () {
            Route::get('/', [NotificationPreferenceController::class, 'index']);
            Route::put('/{type}', [NotificationPreferenceController::class, 'update']);
        });

        Route::prefix('verification')->group(function () {
            Route::post('/', [VerificationController::class, 'submit'])->middleware('throttle:sensitive');
            Route::get('/status', [VerificationController::class, 'status']);
        });

        Route::prefix('admin/metrics')->middleware(['role:admin', 'two-factor'])->group(function () {
            Route::get('/overview', [AdminMetricsController::class, 'overview']);
        });

        Route::prefix('admin/audit-logs')->middleware(['role:superadmin', 'two-factor'])->group(function () {
            Route::get('/', [AuditLogController::class, 'index']);
        });

        Route::prefix('admin/users')->middleware(['role:admin', 'two-factor'])->group(function () {
            Route::get('/', [AdminUserController::class, 'index']);
            Route::get('/{user}', [AdminUserController::class, 'show']);
            Route::post('/{user}/suspend', [AdminUserController::class, 'suspend']);
            Route::post('/{user}/two-factor/reset', [AdminTwoFactorController::class, 'reset'])->middleware('role:superadmin');
            Route::post('/{user}/reactivate', [AdminUserController::class, 'reactivate']);
            Route::post('/{user}/roles', [AdminUserController::class, 'assignRole']);
            Route::delete('/{user}/roles/{role}', [AdminUserController::class, 'stripRole']);
            Route::get('/{user}/grants', [AdminGrantController::class, 'forUser']);
        });

        Route::prefix('admin/agents')->middleware(['role:admin', 'two-factor'])->group(function () {
            Route::post('/{user}/publishing/revoke', [AdminAgentPublishingController::class, 'revoke']);
            Route::post('/{user}/publishing/restore', [AdminAgentPublishingController::class, 'restore']);
        });

        Route::prefix('admin/campaigns')->middleware(['role:admin', 'two-factor'])->group(function () {
            Route::get('/', [AdminCampaignController::class, 'index']);
            Route::get('/{campaign}', [AdminCampaignController::class, 'show']);
            Route::patch('/{campaign}', [AdminCampaignController::class, 'update']);
        });
        Route::prefix('admin/promotions')->middleware(['role:admin', 'two-factor'])->group(function () {
            Route::get('/', [AdminPromotionController::class, 'index']);
            Route::post('/', [AdminPromotionController::class, 'store']);
            Route::post('/preview', [AdminPromotionController::class, 'preview']);
            Route::get('/{promotion}', [AdminPromotionController::class, 'show']);
            Route::put('/{promotion}', [AdminPromotionController::class, 'update']);
            Route::put('/{promotion}/last-day', [AdminPromotionController::class, 'changeLastDay']);
            Route::post('/{promotion}/stop', [AdminPromotionController::class, 'stop']);
            Route::delete('/{promotion}', [AdminPromotionController::class, 'destroy']);
        });

        Route::prefix('admin/grants')->middleware(['role:admin', 'two-factor'])->group(function () {
            Route::post('/', [AdminGrantController::class, 'store']);
        });

        Route::prefix('admin/notification-types')->middleware(['role:admin', 'two-factor'])->group(function () {
            Route::get('/', [AdminNotificationTypeController::class, 'index']);
            Route::patch('/{notificationType}', [AdminNotificationTypeController::class, 'update']);
        });

        Route::prefix('admin/plans')->middleware(['role:admin', 'two-factor'])->group(function () {
            Route::get('/', [AdminPlanController::class, 'index']);
            Route::patch('/{plan}/features/{feature:slug}', [AdminPlanController::class, 'updateFeature'])
                ->withoutScopedBindings();
        });

        Route::prefix('admin/settings')->middleware(['role:admin', 'two-factor'])->group(function () {
            Route::get('/', [AdminPlatformSettingController::class, 'index']);
            Route::patch('/{platformSetting}', [AdminPlatformSettingController::class, 'update']);
        });

        Route::prefix('admin/visits')->middleware(['role:admin', 'two-factor'])->group(function () {
            Route::post('/{visit}/resolve-dispute', [VisitController::class, 'resolveDispute']);
        });

        Route::prefix('admin/reports')->middleware(['role:admin', 'two-factor'])->group(function () {
            Route::get('/', [ReportController::class, 'index']);
            Route::post('/{report}/review', [ReportController::class, 'review']);
        });

        Route::prefix('admin/reviews')->middleware(['role:admin', 'two-factor'])->group(function () {
            Route::get('/', [ReviewController::class, 'adminIndex']);
            Route::patch('/{review}/visibility', [ReviewController::class, 'toggleVisibility']);
        });

        Route::prefix('admin/verifications')->middleware(['role:admin', 'two-factor'])->group(function () {
            Route::get('/', [VerificationController::class, 'pending']);
            Route::get('/{verification}', [VerificationController::class, 'show']);
            Route::post('/{verification}/review', [VerificationController::class, 'review']);
            Route::get('/{verification}/document', [VerificationController::class, 'downloadDocument']);
            Route::get('/{verification}/document-back', [VerificationController::class, 'downloadDocumentBack']);
            Route::get('/{verification}/selfie', [VerificationController::class, 'downloadSelfie']);
        });
    });

});
