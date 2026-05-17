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
