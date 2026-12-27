<?php

use App\Jobs\DiscardAbandonedPhotoCopies;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::useCache(config('cache.limiter'));

Schedule::command('geoip:update')->tuesdays()->at('03:00')->withoutOverlapping();

Schedule::command('subscriptions:check-expiring')->dailyAt('09:00')->withoutOverlapping();

Schedule::command('plans:remind-ending')->dailyAt(config('subscription.reminder_time'))->withoutOverlapping();

Schedule::command('promotions:give')->hourly()->withoutOverlapping();

Schedule::command('visits:process-confirmations')->dailyAt('02:00')->withoutOverlapping();

Schedule::command('subscriptions:expire-lapsed')->dailyAt('03:00')->withoutOverlapping();

Schedule::command('listings:enforce-quota')->dailyAt(config('subscription.sweep_time'))->withoutOverlapping();

Schedule::command('data:erase-expired')->dailyAt(config('retention.time'))->withoutOverlapping();

Schedule::command('media:settle-files')->hourlyAt(20)->withoutOverlapping();

Schedule::job(new DiscardAbandonedPhotoCopies)->hourlyAt(25);
