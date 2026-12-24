<?php

declare(strict_types=1);

use App\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('fails when demo media rows sharing the photo pool are present', function (): void {
    Media::factory()->create(['pool_key' => 'kitchen-01']);

    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain('[FAIL] Demo media present: 1 media rows')
        ->assertFailed();
});

it('passes the demo media check when no row carries a pool_key', function (): void {
    Media::factory()->create();

    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain('[PASS] No demo media rows.');
});
