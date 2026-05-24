<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Visit;
use App\Services\Visit\VisitConfirmationService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
});

it('notifies on login from a new device', function () {
    $user = User::factory()->create();

    $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'password',
        'device_name' => 'iPhone 15 — Safari',
    ])->assertOk();

    $notification = $user->notifications()->where('type', 'login_from_new_device')->sole();
    expect($notification->data['device_name'])->toBe('iPhone 15 — Safari');
});

it('does not re-notify when logging in again from the same device', function () {
    $user = User::factory()->create();

    foreach (range(1, 2) as $ignored) {
        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password',
            'device_name' => 'Pixel 8 — Chrome',
        ])->assertOk();
    }

    expect($user->notifications()->where('type', 'login_from_new_device')->count())->toBe(1);
});

it('notifies again when logging in from a different device', function () {
    $user = User::factory()->create();

    $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'password',
        'device_name' => 'Pixel 8 — Chrome',
    ])->assertOk();

    $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'password',
        'device_name' => 'MacBook Pro — Safari',
    ])->assertOk();

    expect($user->notifications()->where('type', 'login_from_new_device')->count())->toBe(2);
});

it('does not fire a new-device notification on registration', function () {
    $this->postJson('/api/v1/auth/register', [
        'first_name' => 'Ada',
        'last_name' => 'Lovelace',
        'email' => 'ada@example.com',
        'password' => 'secret-pass',
        'password_confirmation' => 'secret-pass',
        'device_name' => 'iPhone 15 — Safari',
    ])->assertCreated();

    $user = User::where('email', 'ada@example.com')->firstOrFail();
    expect($user->notifications()->where('type', 'login_from_new_device')->count())->toBe(0);
});

it('notifies the offending agent when only the renter confirmed', function () {
    $visit = Visit::factory()->renterConfirmed()->create([
        'scheduled_at' => now()->subDays(2),
    ]);

    app(VisitConfirmationService::class)->processOverdue();

    $notification = $visit->agent->notifications()->where('type', 'visit_no_show')->sole();
    expect($notification->data['visit_id'])->toBe($visit->uuid)
        ->and($visit->renter->notifications()->where('type', 'visit_no_show')->count())->toBe(0);
});

it('notifies the renter when neither party confirmed', function () {
    $visit = Visit::factory()->scheduled()->create([
        'scheduled_at' => now()->subDays(2),
    ]);

    app(VisitConfirmationService::class)->processOverdue();

    expect($visit->renter->notifications()->where('type', 'visit_no_show')->count())->toBe(1)
        ->and($visit->agent->notifications()->where('type', 'visit_no_show')->count())->toBe(0);
});
