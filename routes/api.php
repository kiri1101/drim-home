<?php

use App\Http\Controllers\Api\V1\Admin\AdminAgentPublishingController;
use App\Http\Controllers\Api\V1\Admin\AdminCampaignController;
use App\Http\Controllers\Api\V1\Admin\AdminGrantController;
use App\Http\Controllers\Api\V1\Admin\AdminMetricsController;
use App\Http\Controllers\Api\V1\Admin\AdminNotificationTypeController;
use App\Http\Controllers\Api\V1\Admin\AdminPlanController;
use App\Http\Controllers\Api\V1\Admin\AdminPlatformSettingController;
use App\Http\Controllers\Api\V1\Admin\AdminUserController;
use App\Http\Controllers\Api\V1\Admin\AuditLogController;
use App\Http\Controllers\Api\V1\Agent\PublicAgentController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Auth\EmailChangeController;
use App\Http\Controllers\Api\V1\Auth\EmailVerificationController;
use App\Http\Controllers\Api\V1\Auth\PasswordController;
use App\Http\Controllers\Api\V1\Auth\SessionController;
use App\Http\Controllers\Api\V1\Auth\SocialAuthController;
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

/*
|--------------------------------------------------------------------------
| API V1 Routes
|--------------------------------------------------------------------------
*/
Route::prefix('v1')->group(function () {

    // Auth routes (public, rate-limited). Login and register carry their own
    // named limiters rather than the old shared throttle:10,1 — credential
    // stuffing and bulk signup are different threats with different budgets
    // (audit SEC-12). Login layers a per-account failed-attempt counter on top,
    // inside AuthService, so distributed attacks on one account are also capped.
    Route::prefix('auth')->group(function () {
        // Renter signup. The `role` field is gone — agents use their own route, so
        // the endpoint decides the role rather than the payload (audit #25).
        Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register');
        Route::post('/register/agent', [AuthController::class, 'registerAgent'])->middleware('throttle:register');
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

        // Public password recovery. Its own limiter rather than throttle:sensitive,
        // because the threat here is mail-bombing an address someone else owns —
        // that needs a per-email budget, not only a per-IP one.
        Route::post('/password/forgot', [PasswordController::class, 'forgot'])->middleware('throttle:password-reset');
        Route::post('/password/reset', [PasswordController::class, 'reset'])->middleware('throttle:password-reset');

        Route::get('/social/{provider}/redirect', [SocialAuthController::class, 'redirect'])->middleware('throttle:10,1');
        Route::post('/social/{provider}/callback', [SocialAuthController::class, 'callback'])->middleware('throttle:10,1');

        // Public because it is opened from an inbox, where no bearer token exists.
        // The temporary signature is the credential; it is validated in the
        // controller rather than by `signed` middleware so failures can redirect
        // to the SPA instead of showing a mail client a raw 403.
        Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
            ->middleware('throttle:10,1')
            ->name('api.v1.auth.email.verify');

        // Same reasoning: opened from an inbox, signature is the credential.
        Route::get('/email/change/confirm/{id}/{hash}', [EmailChangeController::class, 'confirm'])
            ->middleware('throttle:10,1')
            ->name('api.v1.auth.email.change.confirm');

        Route::get('/email/change/cancel/{id}/{hash}', [EmailChangeController::class, 'cancel'])
            ->middleware('throttle:10,1')
            ->name('api.v1.auth.email.change.cancel');
    });

    // CinetPay payment notification webhook (public — signature verified inside)
    Route::post('/payments/webhook', [PaymentWebhookController::class, 'handle'])
        ->middleware('throttle:webhook')
        ->name('api.v1.payments.webhook');

    /*
     * Public reads. Unthrottled until Phase C1, although each one is an
     * anonymous query a scraper can repeat. `public` limits per device under a
     * per-IP ceiling (AppServiceProvider::visitorLimits()).
     */
    Route::middleware('throttle:public')->group(function () {
        // Public reference data
        Route::get('/property-types', [PropertyTypeController::class, 'index']);
        Route::get('/amenities', [AmenityController::class, 'index']);
        Route::get('/locations/tree', [LocationController::class, 'tree']);
        Route::get('/locations', [LocationController::class, 'index']);
        Route::get('/locations/{location}', [LocationController::class, 'show']);

        // Public pricing: plans on sale and their enforced entitlements (#132)
        Route::get('/plans', [PlanController::class, 'index']);

        // Public listings (browse, search & map)
        Route::get('/listings/map', [ListingController::class, 'map']);
        Route::get('/listings', [ListingController::class, 'index']);
        Route::get('/listings/{listing}', [ListingController::class, 'show']);

        // Public: Agent profile, their live listings, reviews & trust scores
        Route::get('/agents/{user}', [PublicAgentController::class, 'show']);
        Route::get('/agents/{user}/listings', [PublicAgentController::class, 'listings']);
        Route::get('/agents/{user}/reviews', [ReviewController::class, 'agentReviews']);
        Route::get('/trust-scores/{user}', [TrustScoreController::class, 'show']);
    });

    /*
     * Authenticated but reachable with an unconfirmed email address. Everything
     * here is either account identity (who am I), account exit (log out), or the
     * means to finish confirming — locking a user out of these would leave an
     * unverified account with no way forward and no way back.
     */
    Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->prefix('auth')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);

        Route::get('/sessions', [SessionController::class, 'index']);
        Route::delete('/sessions/{id}', [SessionController::class, 'destroy'])->whereNumber('id');
        Route::post('/logout-everywhere', [SessionController::class, 'logoutEverywhere']);

        Route::post('/email/resend', [EmailVerificationController::class, 'resend'])
            ->middleware('throttle:sensitive');

        // Unverified-accessible on purpose: someone who mistyped their address at
        // registration can never confirm it, so this is their only way out.
        Route::post('/email/change', [EmailChangeController::class, 'request'])
            ->middleware('throttle:sensitive');

        // Social accounts have no password, which blocks them from re-authenticating
        // for an email change. This is how they get one.
        Route::post('/password/set', [PasswordController::class, 'set'])
            ->middleware('throttle:sensitive');
    });

    // Auth routes (authenticated). `throttle:api` is the baseline per-user cap;
    // sensitive writes layer a tighter `throttle:sensitive` on top. `verified.email`
    // gates the platform itself: an account is inert until its address is confirmed.
    Route::middleware(['auth:sanctum', 'active', 'throttle:api', 'verified.email'])->group(function () {
        // Profile (self-management — every user has a profile)
        Route::get('/profile', [ProfileController::class, 'show']);
        Route::patch('/profile', [ProfileController::class, 'update']);
        Route::post('/profile/avatar', [ProfileController::class, 'storeAvatar']);
        Route::delete('/profile/avatar', [ProfileController::class, 'destroyAvatar']);

        // Onboarding
        Route::prefix('onboarding')->group(function () {
            Route::get('/situation', [RenterSituationController::class, 'show']);
            Route::post('/situation', [RenterSituationController::class, 'store']);
            Route::put('/situation', [RenterSituationController::class, 'update']);
            Route::post('/situation/complete', [RenterSituationController::class, 'complete']);

            Route::apiResource('search-preferences', SearchPreferenceController::class);
        });

        // Agent properties & listings (role: agent)
        Route::middleware('role:agent')->group(function () {
            Route::apiResource('properties', PropertyController::class);

            Route::get('/my-listings', [ListingController::class, 'myListings']);
            Route::post('/listings', [ListingController::class, 'store']);
            Route::put('/listings/{listing}', [ListingController::class, 'update']);
            /*
             * The one agent action that reaches renters, so the one that needs
             * clearance (audit #25). Everything else in this group — properties,
             * draft listings, media — stays open to any agent, so a new signup can
             * build their inventory while their identity sits in the review queue.
             */
            Route::post('/listings/{listing}/publish', [ListingController::class, 'publish'])
                ->middleware('agent.approved');
            // Rented or sold: bookkeeping on the agent's own listing, so it is
            // not behind agent.approved like publishing is (#53).
            Route::post('/listings/{listing}/conclude', [ListingController::class, 'conclude']);
            Route::post('/listings/{listing}/archive', [ListingController::class, 'archive']);
            Route::delete('/listings/{listing}', [ListingController::class, 'destroy']);

            // Media management
            Route::post('/properties/{property}/media', [MediaController::class, 'store']);
            Route::post('/media/{medium}/primary', [MediaController::class, 'setPrimary']);
            Route::delete('/media/{medium}', [MediaController::class, 'destroy']);
        });

        // Saved listings (any authenticated user)
        Route::get('/saved-listings', [SavedListingController::class, 'index']);
        Route::post('/saved-listings/{listing}', [SavedListingController::class, 'store']);
        Route::delete('/saved-listings/{listing}', [SavedListingController::class, 'destroy']);

        // Reports (Phase 9.3) — user-facing submission, admin endpoints below.
        Route::post('/reports', [ReportController::class, 'store'])->middleware('throttle:sensitive');

        // Reviews
        Route::post('/reviews', [ReviewController::class, 'store'])->middleware('verified.id');
        Route::get('/reviews/{review}', [ReviewController::class, 'show']);

        // Visits
        Route::prefix('visits')->group(function () {
            Route::get('/', [VisitController::class, 'index']);
            Route::post('/', [VisitController::class, 'store'])->middleware('verified.id');
            Route::get('/{visit}', [VisitController::class, 'show']);
            Route::post('/{visit}/accept', [VisitController::class, 'accept']);
            Route::post('/{visit}/confirm', [VisitController::class, 'confirm']);
            Route::post('/{visit}/cancel', [VisitController::class, 'cancel']);
            Route::post('/{visit}/dispute', [VisitController::class, 'dispute']);
        });

        // Chat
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

        // Subscription state + payment initiation (Phase 11.4 + 11.5)
        Route::prefix('subscriptions')->group(function () {
            Route::get('/current', [SubscriptionController::class, 'current']);
            Route::post('/{plan:uuid}/subscribe', [SubscriptionController::class, 'subscribe']);
        });

        // In-app notifications (Phase 10.2)
        Route::prefix('notifications')->group(function () {
            Route::get('/', [NotificationController::class, 'index']);
            Route::post('/read-all', [NotificationController::class, 'readAll']);
            Route::post('/{notification}/read', [NotificationController::class, 'read']);
        });

        /*
         * Web push device registration (#115). Inside `verified.email` with the
         * rest of the authenticated surface: an unconfirmed account should not be
         * accumulating notification endpoints.
         */
        Route::prefix('push-subscriptions')->group(function () {
            Route::post('/', [PushSubscriptionController::class, 'store']);
            Route::delete('/', [PushSubscriptionController::class, 'destroy']);
        });

        // Notification preferences (Phase 12.5)
        Route::prefix('notification-preferences')->group(function () {
            Route::get('/', [NotificationPreferenceController::class, 'index']);
            Route::put('/{type}', [NotificationPreferenceController::class, 'update']);
        });

        // Identity Verification (user)
        Route::prefix('verification')->group(function () {
            Route::post('/', [VerificationController::class, 'submit'])->middleware('throttle:sensitive');
            Route::get('/status', [VerificationController::class, 'status']);
        });

        // Admin: dashboard metrics (Phase 12.3)
        Route::prefix('admin/metrics')->middleware('role:admin')->group(function () {
            Route::get('/overview', [AdminMetricsController::class, 'overview']);
        });

        // Admin: audit trail (Phase 12.1)
        /*
         * Superadmin only — separation of duties. The trail records what
         * administrators do, so administrators must not be its audience; an audit
         * log reviewed by the people it watches is a formality. The owner is the
         * only reader, and their own actions are recorded in it too, because a
         * trail with a hole where the most privileged account sits is not
         * defensible evidence.
         */
        Route::prefix('admin/audit-logs')->middleware('role:superadmin')->group(function () {
            Route::get('/', [AuditLogController::class, 'index']);
        });

        // Admin: user management & moderation (Phase 12.2)
        Route::prefix('admin/users')->middleware('role:admin')->group(function () {
            Route::get('/', [AdminUserController::class, 'index']);
            Route::get('/{user}', [AdminUserController::class, 'show']);
            Route::post('/{user}/suspend', [AdminUserController::class, 'suspend']);
            Route::post('/{user}/reactivate', [AdminUserController::class, 'reactivate']);
            Route::post('/{user}/roles', [AdminUserController::class, 'assignRole']);
            Route::delete('/{user}/roles/{role}', [AdminUserController::class, 'stripRole']);
            Route::get('/{user}/grants', [AdminGrantController::class, 'forUser']);
        });

        // Admin: agent publishing rights — withdrawn and restored independently of
        // identity verification, so a verified agent can be stopped while a case is
        // investigated without pretending their ID is invalid.
        Route::prefix('admin/agents')->middleware('role:admin')->group(function () {
            Route::post('/{user}/publishing/revoke', [AdminAgentPublishingController::class, 'revoke']);
            Route::post('/{user}/publishing/restore', [AdminAgentPublishingController::class, 'restore']);
        });

        // Admin: trial-grant config — campaigns (edit-only) + manual grants (Phase 12.4)
        Route::prefix('admin/campaigns')->middleware('role:admin')->group(function () {
            Route::get('/', [AdminCampaignController::class, 'index']);
            Route::get('/{campaign}', [AdminCampaignController::class, 'show']);
            Route::patch('/{campaign}', [AdminCampaignController::class, 'update']);
        });
        Route::prefix('admin/grants')->middleware('role:admin')->group(function () {
            Route::post('/', [AdminGrantController::class, 'store']);
        });

        // Admin: notification type registry (Phase 12.5)
        Route::prefix('admin/notification-types')->middleware('role:admin')->group(function () {
            Route::get('/', [AdminNotificationTypeController::class, 'index']);
            Route::patch('/{notificationType}', [AdminNotificationTypeController::class, 'update']);
        });

        // Admin: plan entitlements — edit what each tier allows (#101)
        Route::prefix('admin/plans')->middleware('role:admin')->group(function () {
            Route::get('/', [AdminPlanController::class, 'index']);
            // withoutScopedBindings: a nested parameter with a custom key is
            // scoped to its parent by default, which would resolve {feature}
            // through $plan->features() and 404 on any feature the plan does not
            // already carry — exactly the case this endpoint needs to support.
            Route::patch('/{plan}/features/{feature:slug}', [AdminPlanController::class, 'updateFeature'])
                ->withoutScopedBindings();
        });

        // Admin: platform settings — slim DB override store (Phase 12.6)
        Route::prefix('admin/settings')->middleware('role:admin')->group(function () {
            Route::get('/', [AdminPlatformSettingController::class, 'index']);
            Route::patch('/{platformSetting}', [AdminPlatformSettingController::class, 'update']);
        });

        // Admin: Visit dispute resolution (Phase 9.2)
        Route::prefix('admin/visits')->middleware('role:admin')->group(function () {
            Route::post('/{visit}/resolve-dispute', [VisitController::class, 'resolveDispute']);
        });

        // Admin: Report triage (Phase 9.3)
        Route::prefix('admin/reports')->middleware('role:admin')->group(function () {
            Route::get('/', [ReportController::class, 'index']);
            Route::post('/{report}/review', [ReportController::class, 'review']);
        });

        // Admin: Review management
        Route::prefix('admin/reviews')->middleware('role:admin')->group(function () {
            Route::get('/', [ReviewController::class, 'adminIndex']);
            Route::patch('/{review}/visibility', [ReviewController::class, 'toggleVisibility']);
        });

        // Admin: Verification management
        Route::prefix('admin/verifications')->middleware('role:admin')->group(function () {
            Route::get('/', [VerificationController::class, 'pending']);
            Route::post('/{verification}/review', [VerificationController::class, 'review']);
            Route::get('/{verification}/document', [VerificationController::class, 'downloadDocument']);
            Route::get('/{verification}/document-back', [VerificationController::class, 'downloadDocumentBack']);
            Route::get('/{verification}/selfie', [VerificationController::class, 'downloadSelfie']);
        });
    });

});
