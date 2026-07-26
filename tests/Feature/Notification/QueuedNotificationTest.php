<?php

declare(strict_types=1);

use App\Models\User;
use App\Notifications\IdentityVerifiedNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

/*
 * Audit #32 / epic #83 slice 1. Notification delivery moved off the request that
 * triggers it, now that the deployment runs a queue worker and mail is joining
 * the channel list.
 *
 * Note this suite runs with QUEUE_CONNECTION=sync (phpunit.xml), so jobs execute
 * inline and no assertion here proves a worker exists in production. That is the
 * point of the first test: it pins the contract in code, because the environment
 * that would break it is one the test suite cannot reach.
 */

it('queues every notification the platform sends', function () {
    $files = glob(app_path('Notifications/*.php'));

    expect($files)->not->toBeEmpty();

    foreach ($files as $file) {
        $reflection = new ReflectionClass('App\\Notifications\\'.basename($file, '.php'));

        if ($reflection->isAbstract()) {
            continue;
        }

        expect($reflection->implementsInterface(ShouldQueue::class))
            ->toBeTrue("{$reflection->getName()} must extend QueuedNotification so delivery stays off the request.");
    }
});

it('pushes delivery onto the queue instead of sending inline', function () {
    Queue::fake();

    User::factory()->create()->notify(new IdentityVerifiedNotification);

    Queue::assertPushed(SendQueuedNotifications::class);
});

it('holds queued work until the surrounding transaction commits', function () {
    // Several services dispatch their events inside DB::transaction(); without
    // this a worker can read a row the transaction has not committed yet. Set on
    // the connection rather than per job so no future class can forget it.
    expect(config('queue.connections.database.after_commit'))->toBeTrue();
});

it('bounds retries so an undeliverable notification lands in failed_jobs', function () {
    $notification = new IdentityVerifiedNotification;

    expect($notification->tries)->toBe(3)
        ->and($notification->backoff)->toBe([10, 60, 300]);
});
