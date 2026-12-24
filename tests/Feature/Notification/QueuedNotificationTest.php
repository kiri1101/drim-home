<?php

declare(strict_types=1);

use App\Models\User;
use App\Notifications\IdentityVerifiedNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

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
    expect(config('queue.connections.database.after_commit'))->toBeTrue();
});

it('bounds retries so an undeliverable notification lands in failed_jobs', function () {
    $notification = new IdentityVerifiedNotification;

    expect($notification->tries)->toBe(3)
        ->and($notification->backoff)->toBe([10, 60, 300]);
});
