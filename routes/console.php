<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('geoip:update')->tuesdays()->at('03:00')->withoutOverlapping();

// Daily 09:00 UTC — fire SubscriptionExpiring events for paid subscriptions
// ending in the next 3 days. Phase 10 will subscribe a notification listener.
Schedule::command('subscriptions:check-expiring')->dailyAt('09:00')->withoutOverlapping();

// Daily 02:00 UTC — process overdue visit confirmations (no-show mechanic).
// Low-traffic window so trust score recomputes don't compete with peak load.
Schedule::command('visits:process-confirmations')->dailyAt('02:00')->withoutOverlapping();

// Daily 03:00 UTC — close the subscription lifecycle: ACTIVE rows past ends_at
// become EXPIRED (audit #51). Bookkeeping only; entitlement is time-based and
// unaffected. Runs before the quota sweep so anything reading status downstream
// sees honest state.
Schedule::command('subscriptions:expire-lapsed')->dailyAt('03:00')->withoutOverlapping();

// Daily 04:00 UTC — return over-limit agents' live listings to draft (#101).
// Its own slot rather than alongside the 02:00 job: this one reads plan state and
// writes listings, and there is no reason to contend with trust-score recomputes.
// Ahead of the 09:00 expiry reminder so an agent is never warned about listings
// that came down hours earlier.
Schedule::command('listings:enforce-quota')->dailyAt('04:00')->withoutOverlapping();
