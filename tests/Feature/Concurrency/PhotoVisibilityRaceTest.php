<?php

declare(strict_types=1);

use App\Enums\MarketActivityStatus;
use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Property;
use App\Models\User;
use App\Services\Admin\AgentPublishingService;
use App\Services\Admin\UserModerationService;
use App\Services\Listing\KeptListingsService;
use App\Services\Listing\ListingQuotaService;
use App\Services\Listing\ListingService;
use App\Services\Listing\PropertyService;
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
        $kept = Property::factory()->create(['owner_id' => $test->agent->id]);
        MarketActivity::factory()->active()->count(2)->create(['user_id' => $test->agent->id, 'property_id' => $kept->id]);
        app(ListingQuotaService::class)->sweepOverLimitAgents();
    }],
]);

function rightAfter(string $statement, Closure $work): object
{
    $change = (object) ['happened' => false];

    DB::listen(function (QueryExecuted $query) use ($statement, $work, $change): void {
        if ($change->happened || ! str_contains(strtolower($query->sql), $statement)) {
            return;
        }

        $change->happened = true;
        $work();
    });

    return $change;
}

it('refuses to delete a listing that went live after the first check', function (): void {
    $this->rental->update(['status' => MarketActivityStatus::DRAFT->value]);
    $publish = rightAfter('from "market_activities" where "uuid"', fn () => app(ListingService::class)->publish(MarketActivity::query()->findOrFail($this->rental->id)));

    $this->actingAs($this->agent)
        ->deleteJson("/api/v1/listings/{$this->rental->uuid}")
        ->assertForbidden()
        ->assertJsonPath('code', 'CONTENT_IS_PUBLISHED');

    expect($publish->happened)->toBeTrue()
        ->and($this->rental->fresh()->trashed())->toBeFalse();
});

it('refuses to delete a property whose listing went live after the first check', function (): void {
    MarketActivity::query()->update(['status' => MarketActivityStatus::DRAFT->value]);
    $publish = rightAfter('exists(select * from "market_activities"', fn () => app(ListingService::class)->publish(MarketActivity::query()->findOrFail($this->rental->id)));

    $this->actingAs($this->agent)
        ->deleteJson("/api/v1/properties/{$this->property->uuid}")
        ->assertForbidden()
        ->assertJsonPath('code', 'CONTENT_IS_PUBLISHED');

    expect($publish->happened)->toBeTrue()
        ->and($this->property->fresh()->trashed())->toBeFalse();
});

it('refuses to edit a listing that went live after the first check', function (): void {
    $this->rental->update(['status' => MarketActivityStatus::DRAFT->value, 'price' => 100_000]);
    $publish = rightAfter('from "market_activities" where "uuid"', fn () => app(ListingService::class)->publish(MarketActivity::query()->findOrFail($this->rental->id)));

    $this->actingAs($this->agent)
        ->putJson("/api/v1/listings/{$this->rental->uuid}", ['price' => 5])
        ->assertForbidden()
        ->assertJsonPath('code', 'CONTENT_IS_PUBLISHED');

    expect($publish->happened)->toBeTrue()
        ->and((float) $this->rental->fresh()->price)->toBe(100_000.0);
});

it('refuses to edit a property whose listing went live after the first check', function (): void {
    MarketActivity::query()->update(['status' => MarketActivityStatus::DRAFT->value]);
    $title = $this->property->title;
    $publish = rightAfter('exists(select * from "market_activities"', fn () => app(ListingService::class)->publish(MarketActivity::query()->findOrFail($this->rental->id)));

    $this->actingAs($this->agent)
        ->putJson("/api/v1/properties/{$this->property->uuid}", ['title' => 'Something else'])
        ->assertForbidden()
        ->assertJsonPath('code', 'CONTENT_IS_PUBLISHED');

    expect($publish->happened)->toBeTrue()
        ->and($this->property->fresh()->title)->toBe($title);
});

it('locks the agent before their properties when publishing is revoked', function (): void {
    $statements = [];
    DB::listen(function (QueryExecuted $query) use (&$statements): void {
        $statements[] = strtolower($query->sql);
    });

    app(AgentPublishingService::class)->revoke($this->agent, User::factory()->withRole('admin')->create(), 'Fraud.', takeDownListings: true);

    $agent = array_find_key($statements, fn (string $sql): bool => str_contains($sql, 'from "users"') && str_ends_with($sql, 'for share'));
    $properties = array_find_key($statements, fn (string $sql): bool => str_starts_with($sql, 'select "id" from "properties"') && str_ends_with($sql, 'for update'));

    expect($agent)->not->toBeNull()
        ->and($properties)->toBeGreaterThan($agent);
});

it('locks the agent before their properties when the nightly check takes listings down', function (): void {
    MarketActivity::factory()->active()->count(2)->create(['user_id' => $this->agent->id, 'property_id' => $this->property->id]);
    $statements = [];
    DB::listen(function (QueryExecuted $query) use (&$statements): void {
        $statements[] = strtolower($query->sql);
    });

    app(ListingQuotaService::class)->sweepOverLimitAgents();

    $agent = array_find_key($statements, fn (string $sql): bool => str_contains($sql, 'from "users"') && str_ends_with($sql, 'for update'));
    $properties = array_find_key($statements, fn (string $sql): bool => str_starts_with($sql, 'select "id" from "properties"') && str_ends_with($sql, 'for update'));

    $ranking = array_find_key($statements, fn (string $sql): bool => str_contains($sql, 'saves_count'));

    expect($agent)->not->toBeNull()
        ->and($properties)->toBeGreaterThan($agent)
        ->and($ranking)->toBeGreaterThan($properties);
});

it('makes a publish wait while a change checks that nothing is live', function (string $check, Closure $change): void {
    MarketActivity::query()->update(['status' => MarketActivityStatus::DRAFT->value]);
    $change = $change($this);
    $second = duringFirst($check, fn () => app(ListingService::class)->publish(MarketActivity::query()->findOrFail($this->rental->id)));

    $change();

    expect($second->started)->toBeTrue()
        ->and($second->hadToWait)->toBeTrue()
        ->and($this->rental->fresh()->status)->toBe(MarketActivityStatus::DRAFT);
})->with([
    'edited listing' => ['select * from "market_activities" where', function ($test): Closure {
        $listing = $test->rental->fresh();

        return fn () => app(ListingService::class)->update($listing, ['price' => 5]);
    }],
    'edited property' => ['exists(select * from "market_activities"', fn ($test): Closure => fn () => app(PropertyService::class)->update($test->property, ['title' => 'Other'])],
    'deleted listing' => ['select * from "market_activities" where', function ($test): Closure {
        $listing = $test->rental->fresh();

        return fn () => app(ListingService::class)->delete($listing);
    }],
    'deleted property' => ['exists(select * from "market_activities"', fn ($test): Closure => fn () => app(PropertyService::class)->delete($test->property)],
]);

it('does not publish what was deleted while the publish waited', function (Closure $delete): void {
    $this->rental->update(['status' => MarketActivityStatus::DRAFT->value]);
    $deletion = rightAfter('for update', fn () => $delete($this));

    $this->actingAs($this->agent)
        ->postJson("/api/v1/listings/{$this->rental->uuid}/publish")
        ->assertNotFound();

    expect($deletion->happened)->toBeTrue()
        ->and(MarketActivity::withTrashed()->find($this->rental->id)->status)->toBe(MarketActivityStatus::DRAFT);
})->with([
    'listing' => [fn ($test) => MarketActivity::query()->whereKey($test->rental->id)->delete()],
    'property' => [fn ($test) => Property::query()->whereKey($test->property->id)->delete()],
]);

it('refuses a publish when the agent lost the right to publish while it waited', function (array $change, string $code): void {
    $this->rental->update(['status' => MarketActivityStatus::DRAFT->value]);
    $loss = rightAfter('for update', fn () => $this->agent->profile()->update($change));

    $this->actingAs($this->agent)
        ->postJson("/api/v1/listings/{$this->rental->uuid}/publish")
        ->assertForbidden()
        ->assertJsonPath('code', $code);

    expect($loss->happened)->toBeTrue()
        ->and($this->rental->fresh()->status)->toBe(MarketActivityStatus::DRAFT);
})->with([
    'publishing revoked' => [['publishing_enabled_at' => null], 'AGENT_NOT_APPROVED'],
    'suspended' => [['status' => 'suspended'], 'ACCOUNT_SUSPENDED'],
]);

it('locks the agent before the new listing locks its property', function (): void {
    $statements = [];
    DB::listen(function (QueryExecuted $query) use (&$statements): void {
        $statements[] = strtolower($query->sql);
    });

    app(ListingService::class)->store($this->agent, [
        ...$this->rental->only(['type', 'price', 'visit_fee', 'currency_id', 'country_id']),
        'property_id' => $this->property->uuid,
    ]);

    $lock = array_find_key($statements, fn (string $sql): bool => str_contains($sql, 'from "users"') && str_ends_with($sql, 'for share'));
    $insert = array_find_key($statements, fn (string $sql): bool => str_starts_with($sql, 'insert into "market_activities"'));

    expect($lock)->not->toBeNull()
        ->and($insert)->toBeGreaterThan($lock);
});

it('locks the agent and their properties before saving the listings to keep', function (): void {
    $statements = [];
    DB::listen(function (QueryExecuted $query) use (&$statements): void {
        $statements[] = strtolower($query->sql);
    });

    app(KeptListingsService::class)->choose($this->agent, [$this->rental->uuid]);

    $agent = array_find_key($statements, fn (string $sql): bool => str_contains($sql, 'from "users"') && str_ends_with($sql, 'for update'));
    $properties = array_find_key($statements, fn (string $sql): bool => str_starts_with($sql, 'select "id" from "properties"') && str_ends_with($sql, 'for update'));
    $update = array_find_key($statements, fn (string $sql): bool => str_starts_with($sql, 'update "market_activities" set "kept_at"'));

    expect($agent)->not->toBeNull()
        ->and($properties)->toBeGreaterThan($agent)
        ->and($update)->toBeGreaterThan($properties);
});
