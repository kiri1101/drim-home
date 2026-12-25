<?php

declare(strict_types=1);

use App\Enums\MarketActivityStatus;
use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Property;
use App\Models\User;
use App\Services\Admin\AgentPublishingService;
use App\Services\Admin\UserModerationService;
use App\Services\Listing\ListingQuotaService;
use App\Services\Listing\ListingService;
use App\Services\Media\MediaPipeline;
use Database\Seeders\CountrySeeder;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\PlanSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

uses(DatabaseMigrations::class);

beforeEach(function (): void {
    $this->seed([RoleSeeder::class, CurrencySeeder::class, CountrySeeder::class, FeatureSeeder::class, PlanSeeder::class]);
    Storage::fake('public');
    Storage::fake('local');
    Notification::fake();
    config([
        'media.min_photos_to_publish' => 0,
        'database.connections.second' => config('database.connections.'.config('database.default')),
    ]);

    $this->agent = User::factory()->withRole('agent')->publishingEnabled()->create();
    $this->property = Property::factory()->create(['owner_id' => $this->agent->id]);
    [$this->rental, $this->sale] = MarketActivity::factory()->active()->count(2)
        ->create(['user_id' => $this->agent->id, 'property_id' => $this->property->id])->all();
    $this->photo = Media::factory()->create(['mediable_type' => Property::class, 'mediable_id' => $this->property->id, 'type' => 'image', 'url' => '']);
    $this->photo->forceFill(['processed_at' => now(), 'width' => 1600, 'height' => 1200])->save();
    $this->path = MediaPipeline::variantPath($this->photo, 400, 'webp');
    Storage::disk('public')->put($this->path, 'bytes');
});

afterEach(fn () => DB::purge('second'));

function duringFirst(string $statement, Closure $work): object
{
    $second = (object) ['started' => false, 'hadToWait' => false];

    DB::listen(function (QueryExecuted $query) use ($statement, $work, $second): void {
        if ($second->started || $query->connectionName === 'second' || ! str_contains($query->sql, $statement)) {
            return;
        }

        $second->started = true;
        $first = DB::getDefaultConnection();
        DB::connection('second')->statement("SET lock_timeout = '300ms'");
        DB::setDefaultConnection('second');

        try {
            $work();
        } catch (QueryException $e) {
            $second->hadToWait = $e->getCode() === '55P03';
        } finally {
            DB::setDefaultConnection($first);
        }
    });

    return $second;
}

it('hides the photos when both listings of a property are archived at the same time', function (): void {
    $archiveSale = fn () => app(ListingService::class)->archive(MarketActivity::query()->findOrFail($this->sale->id));
    $second = duringFirst('exists(select * from "market_activities"', $archiveSale);

    app(ListingService::class)->archive($this->rental);

    expect($second->started)->toBeTrue()
        ->and($second->hadToWait)->toBeTrue();
    Storage::disk('public')->assertExists($this->path);

    $archiveSale();

    Storage::disk('public')->assertMissing($this->path);
});

it('keeps the photos when a listing goes live while its last live sibling is archived', function (): void {
    $this->sale->update(['status' => MarketActivityStatus::DRAFT->value]);
    $archiveRental = fn () => app(ListingService::class)->archive(MarketActivity::query()->findOrFail($this->rental->id));
    $second = duringFirst('update "media" set "files_pending_since"', $archiveRental);

    app(ListingService::class)->publish($this->sale->fresh());

    expect($second->started)->toBeTrue()
        ->and($second->hadToWait)->toBeTrue();

    $archiveRental();

    Storage::disk('public')->assertExists($this->path);
    expect($this->photo->fresh()->concealed_at)->toBeNull();
});

it('locks the property before its listings on every path that takes a listing down', function (Closure $takeDown): void {
    $statements = [];
    DB::listen(function (QueryExecuted $query) use (&$statements): void {
        $statements[] = strtolower($query->sql);
    });

    $takeDown($this);

    $lock = array_find_key($statements, fn (string $sql): bool => str_starts_with($sql, 'select * from "properties"') && str_ends_with($sql, 'for update'));
    $update = array_find_key($statements, fn (string $sql): bool => preg_match('/update "?market_activities"?\s+set/', $sql) === 1);

    expect($lock)->not->toBeNull()
        ->and($update)->toBeGreaterThan($lock);
    Storage::disk('public')->assertExists($this->path);
})->with([
    'archive' => [fn ($test) => app(ListingService::class)->archive($test->rental)],
    'rented or sold' => [fn ($test) => app(ListingService::class)->conclude($test->rental)],
]);

it('locks the properties before the listings when an agent loses them all', function (Closure $takeDown): void {
    $statements = [];
    DB::listen(function (QueryExecuted $query) use (&$statements): void {
        $statements[] = strtolower($query->sql);
    });

    $takeDown($this);

    $lock = array_find_key($statements, fn (string $sql): bool => str_starts_with($sql, 'select "id" from "properties"') && str_ends_with($sql, 'for update'));
    $update = array_find_key($statements, fn (string $sql): bool => preg_match('/update "?market_activities"?\s+set/', $sql) === 1);

    expect($lock)->not->toBeNull()
        ->and($update)->toBeGreaterThan($lock);
    Storage::disk('public')->assertMissing($this->path);
})->with([
    'suspended' => [fn ($test) => app(UserModerationService::class)->suspend($test->agent, User::factory()->withRole('admin')->create(), 'Fraud.')],
    'publishing revoked' => [fn ($test) => app(AgentPublishingService::class)->revoke($test->agent, User::factory()->withRole('admin')->create(), 'Fraud.', takeDownListings: true)],
    'over the limit' => [function ($test): void {
        MarketActivity::factory()->active()->create(['user_id' => $test->agent->id, 'property_id' => $test->property->id]);
        app(ListingQuotaService::class)->sweepOverLimitAgents();
    }],
]);
