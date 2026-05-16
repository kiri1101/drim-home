<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Soft paywall grace window
    |--------------------------------------------------------------------------
    | Number of days after an active grant or paid subscription expires that
    | feature access is still permitted as if the plan were active. During
    | this window FeatureGateService::can()/limit() respond as before, but the
    | SubscriptionResource exposes `is_in_grace_period=true` so the frontend
    | can render an upgrade banner. Once the window closes the feature is
    | hard-locked.
    */
    'grace_days' => (int) env('SUBSCRIPTION_GRACE_DAYS', 7),
];
