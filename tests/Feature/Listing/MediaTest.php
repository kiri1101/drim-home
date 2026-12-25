<?php

declare(strict_types=1);

use App\Models\Media;
use App\Models\Property;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

it('uploads media for a property', function () {
    Storage::fake('local');
    Storage::fake('public');

    $agent = User::factory()->withRole('agent')->create();
    $property = Property::factory()->create(['owner_id' => $agent->id]);

    $response = $this->actingAs($agent)->postJson("/api/v1/properties/{$property->uuid}/media", [
        'files' => [
            UploadedFile::fake()->image('photo1.jpg', 800, 600),
            UploadedFile::fake()->image('photo2.png', 1024, 768),
        ],
    ]);

    $response->assertCreated()
        ->assertJsonCount(2, 'data');

    expect(Media::where('mediable_id', $property->id)->count())->toBe(2);
});

it('sets first uploaded image as primary', function () {
    Storage::fake('local');
    Storage::fake('public');

    $agent = User::factory()->withRole('agent')->create();
    $property = Property::factory()->create(['owner_id' => $agent->id]);

    $this->actingAs($agent)->postJson("/api/v1/properties/{$property->uuid}/media", [
        'files' => [
            UploadedFile::fake()->image('photo1.jpg'),
        ],
    ]);

    $media = Media::where('mediable_id', $property->id)->first();
    expect($media->is_primary)->toBeTrue();
});

it('forbids uploading media to another agents property', function () {
    Storage::fake('local');
    Storage::fake('public');

    $agent = User::factory()->withRole('agent')->create();
    $other = User::factory()->withRole('agent')->create();
    $property = Property::factory()->create(['owner_id' => $other->id]);

    $response = $this->actingAs($agent)->postJson("/api/v1/properties/{$property->uuid}/media", [
        'files' => [UploadedFile::fake()->image('photo.jpg')],
    ]);

    $response->assertForbidden();
});

it('sets a media item as primary', function () {
    Storage::fake('local');
    Storage::fake('public');

    $agent = User::factory()->withRole('agent')->create();
    $property = Property::factory()->create(['owner_id' => $agent->id]);

    $media1 = Media::factory()->primary()->forProperty($property)->create();
    $media2 = Media::factory()->forProperty($property)->create();

    $response = $this->actingAs($agent)->postJson("/api/v1/media/{$media2->uuid}/primary");

    $response->assertOk()
        ->assertJsonPath('data.is_primary', true);

    expect($media1->fresh()->is_primary)->toBeFalse();
    expect($media2->fresh()->is_primary)->toBeTrue();
});

it('deletes a media item', function () {
    Storage::fake('local');
    Storage::fake('public');

    $agent = User::factory()->withRole('agent')->create();
    $property = Property::factory()->create(['owner_id' => $agent->id]);
    $media = Media::factory()->forProperty($property)->create(['url' => 'test/photo.jpg']);

    Storage::disk('local')->put('test/photo.jpg', 'fake-content');

    $response = $this->actingAs($agent)->deleteJson("/api/v1/media/{$media->uuid}");

    $response->assertNoContent();
    $this->assertDatabaseMissing('media', ['id' => $media->id]);
    Storage::disk('local')->assertMissing('test/photo.jpg');
});

it('forbids deleting another agents media', function () {
    $agent = User::factory()->withRole('agent')->create();
    $other = User::factory()->withRole('agent')->create();
    $property = Property::factory()->create(['owner_id' => $other->id]);
    $media = Media::factory()->forProperty($property)->create();

    $response = $this->actingAs($agent)->deleteJson("/api/v1/media/{$media->uuid}");

    $response->assertForbidden();
});

it('validates file types on upload', function () {
    Storage::fake('local');
    Storage::fake('public');

    $agent = User::factory()->withRole('agent')->create();
    $property = Property::factory()->create(['owner_id' => $agent->id]);

    $response = $this->actingAs($agent)->postJson("/api/v1/properties/{$property->uuid}/media", [
        'files' => [
            UploadedFile::fake()->create('document.pdf', 100),
        ],
    ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['files.0']);
});

it('requires agent role for media operations', function () {
    $renter = User::factory()->withRole('renter')->create();
    $property = Property::factory()->create();

    $response = $this->actingAs($renter)->postJson("/api/v1/properties/{$property->uuid}/media", [
        'files' => [UploadedFile::fake()->image('photo.jpg')],
    ]);

    $response->assertForbidden();
});
