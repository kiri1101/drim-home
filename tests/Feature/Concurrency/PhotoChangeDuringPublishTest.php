<?php

declare(strict_types=1);

use App\Enums\MarketActivityStatus;
use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Property;
use App\Models\User;
use App\Services\Listing\ListingService;
use App\Services\Listing\MediaService;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/*
 * #243, from the race-condition inventory (epic #239): a photo change racing a
 * publish. The #102 freeze is checked by the policy before the write; a publish
 * committing in between used to let the change land on a live listing, past the
 * publish gates. Photo writes and publishes now take the property's row lock,
 * and the photo writes check the freeze again under it.
 */

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('public');
    Storage::fake('local');
});

/**
 * @return array{0: User, 1: Property, 2: MarketActivity}
 */
function draftOnItsProperty(): array
{
    $agent = User::factory()->withRole('agent')->publishingEnabled()->create();
    $property = Property::factory()->create(['owner_id' => $agent->id]);
    $listing = MarketActivity::factory()->draft()->create(['user_id' => $agent->id, 'property_id' => $property->id]);

    return [$agent, $property, $listing];
}

function photoOn(Property $property, bool $primary = false): Media
{
    $path = 'properties/'.$property->uuid.'/'.fake()->uuid().'.jpg';
    Storage::disk('public')->put($path, 'bytes');

    return $property->media()->create([
        'type' => 'image', 'url' => $path, 'mime_type' => 'image/jpeg',
        'size' => 10, 'is_primary' => $primary, 'order' => 0,
    ]);
}

/**
 * Makes the listing live straight after the policy's freeze check passes: the
 * moment a publish committing between that check and the write lands in.
 */
function publishRightAfterTheFreezeCheck(MarketActivity $listing): void
{
    $done = false;

    DB::listen(function (QueryExecuted $query) use ($listing, &$done): void {
        if ($done || ! str_contains($query->sql, 'exists(select * from "market_activities"')) {
            return;
        }

        $done = true;
        MarketActivity::query()->whereKey($listing->id)->update(['status' => MarketActivityStatus::ACTIVE->value]);
    });
}

/** @return list<string> the SQL a callback issued, in order */
function statementsDuring(Closure $callback): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();

    $callback();

    $statements = array_column(DB::getQueryLog(), 'query');

    DB::disableQueryLog();

    return $statements;
}

function propertyLockIn(array $statements): ?int
{
    return array_find_key($statements, fn (string $sql): bool => str_starts_with($sql, 'select * from "properties"') && str_ends_with($sql, 'for update'));
}

// ── The freeze, checked again under the lock ──────────────────────

it('refuses a photo delete whose listing went live after the freeze check, and keeps the file', function () {
    [$agent, $property, $listing] = draftOnItsProperty();
    $photo = photoOn($property);

    publishRightAfterTheFreezeCheck($listing);

    $this->actingAs($agent)
        ->deleteJson("/api/v1/media/{$photo->uuid}")
        ->assertForbidden()
        ->assertJsonPath('code', 'CONTENT_IS_PUBLISHED');

    expect(Media::query()->whereKey($photo->id)->exists())->toBeTrue();
    Storage::disk('public')->assertExists($photo->url);
});

it('refuses a new cover photo whose listing went live after the freeze check', function () {
    [$agent, $property, $listing] = draftOnItsProperty();
    $cover = photoOn($property, primary: true);
    $other = photoOn($property);

    publishRightAfterTheFreezeCheck($listing);

    $this->actingAs($agent)
        ->postJson("/api/v1/media/{$other->uuid}/primary")
        ->assertForbidden()
        ->assertJsonPath('code', 'CONTENT_IS_PUBLISHED');

    expect($cover->fresh()->is_primary)->toBeTrue()
        ->and($other->fresh()->is_primary)->toBeFalse();
});

it('refuses an upload whose listing went live after the freeze check, and stores nothing', function () {
    Queue::fake();
    [$agent, $property, $listing] = draftOnItsProperty();

    publishRightAfterTheFreezeCheck($listing);

    $this->actingAs($agent)
        ->postJson("/api/v1/properties/{$property->uuid}/media", [
            'files' => [UploadedFile::fake()->image('late.jpg', 1200, 900)],
        ])
        ->assertForbidden()
        ->assertJsonPath('code', 'CONTENT_IS_PUBLISHED');

    expect($property->media()->count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

// ── The lock, taken before the read or the write ──────────────────

it('locks the property before the publish reads its photos', function () {
    $agent = User::factory()->withRole('agent')->publishingEnabled()->create();
    $listing = MarketActivity::factory()->draft()->withPhotos()->create(['user_id' => $agent->id]);

    $statements = statementsDuring(fn () => app(ListingService::class)->publish($listing));

    $lock = propertyLockIn($statements);
    $photos = array_find_key($statements, fn (string $sql): bool => str_starts_with($sql, 'select * from "media"'));

    expect($lock)->not->toBeNull()
        ->and($photos)->not->toBeNull()
        ->and($lock)->toBeLessThan($photos);
});

it('locks the property before deleting a photo or moving the cover', function () {
    [, $property] = draftOnItsProperty();
    $cover = photoOn($property, primary: true);
    $other = photoOn($property);

    $moving = statementsDuring(fn () => app(MediaService::class)->setPrimary($other));
    $deleting = statementsDuring(fn () => app(MediaService::class)->delete($cover));

    $moved = array_find_key($moving, fn (string $sql): bool => str_starts_with($sql, 'update "media"'));
    $deleted = array_find_key($deleting, fn (string $sql): bool => str_starts_with($sql, 'delete from "media"') || str_starts_with($sql, 'update "media" set "deleted_at"'));

    expect(propertyLockIn($moving))->not->toBeNull()
        ->and($moved)->not->toBeNull()
        ->and(propertyLockIn($moving))->toBeLessThan($moved)
        ->and(propertyLockIn($deleting))->not->toBeNull()
        ->and($deleted)->not->toBeNull()
        ->and(propertyLockIn($deleting))->toBeLessThan($deleted);
});
