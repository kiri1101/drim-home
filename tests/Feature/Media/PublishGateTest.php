<?php

declare(strict_types=1);

use App\Enums\MarketActivityStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Property;
use App\Models\User;
use App\Services\Listing\ListingService;
use App\Services\Media\ImageSignature;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('local');
    Storage::fake('public');

    config(['media.min_photos_to_publish' => 0]);
});

function gateAgent(): User
{
    return User::factory()->withRole('agent')->publishingEnabled()->create();
}

function photo(Property $property, array $attributes = []): Media
{
    $media = $property->media()->create([
        'type' => 'image',
        'url' => '',
        'mime_type' => 'image/jpeg',
        'size' => 2048,
        'is_primary' => $property->media()->count() === 0,
        'order' => $property->media()->count(),
    ]);

    $media->forceFill(array_merge([
        'processed_at' => now(),
        'width' => 1600,
        'height' => 1200,
        'perceptual_hash' => 'ffffffff00000000',
        'sharpness' => 500.0,
    ], $attributes))->save();

    return $media;
}

function draftFor(User $agent, Property $property): MarketActivity
{
    return MarketActivity::factory()->draft()->create([
        'user_id' => $agent->id,
        'property_id' => $property->id,
    ]);
}

function publish(MarketActivity $listing): MarketActivity
{
    return app(ListingService::class)->publish($listing);
}

it('refuses to publish a listing whose photo is too small to serve', function () {
    $agent = gateAgent();
    $property = Property::factory()->create(['owner_id' => $agent->id]);
    photo($property, ['width' => 320, 'height' => 240]);

    expect(fn () => publish(draftFor($agent, $property)))
        ->toThrow(BusinessRuleException::class);
});

it('publishes when every photo clears the resolution floor', function () {
    $agent = gateAgent();
    $property = Property::factory()->create(['owner_id' => $agent->id]);
    photo($property);

    expect(publish(draftFor($agent, $property))->status)->toBe(MarketActivityStatus::ACTIVE);
});

it('refuses a second photo that is a near-duplicate of the first', function () {
    $agent = gateAgent();
    $property = Property::factory()->create(['owner_id' => $agent->id]);
    photo($property, ['perceptual_hash' => 'ffffffff00000000']);
    photo($property, ['perceptual_hash' => 'ffffffff00000001']);

    expect(fn () => publish(draftFor($agent, $property)))
        ->toThrow(BusinessRuleException::class);
});

it('allows genuinely different photos of the same property', function () {
    $agent = gateAgent();
    $property = Property::factory()->create(['owner_id' => $agent->id]);
    photo($property, ['perceptual_hash' => 'ffffffff00000000']);
    photo($property, ['perceptual_hash' => '0f0f0f0ff0f0f0f0']);

    expect(publish(draftFor($agent, $property))->status)->toBe(MarketActivityStatus::ACTIVE);
});

it('refuses a photo that is unusably blurred', function () {
    $agent = gateAgent();
    $property = Property::factory()->create(['owner_id' => $agent->id]);
    photo($property, ['sharpness' => 1.0]);

    expect(fn () => publish(draftFor($agent, $property)))
        ->toThrow(BusinessRuleException::class);
});

it('tolerates a merely soft photo, because low light is not a defect', function () {
    config(['media.gates.min_sharpness' => 20.0]);

    $agent = gateAgent();
    $property = Property::factory()->create(['owner_id' => $agent->id]);
    photo($property, ['sharpness' => 45.0]);

    expect(publish(draftFor($agent, $property))->status)->toBe(MarketActivityStatus::ACTIVE);
});

it('waits for photos the pipeline has not reached yet, and says so', function (bool $gatesOn) {
    config(['media.gates.enabled' => $gatesOn]);

    $agent = gateAgent();
    $property = Property::factory()->create(['owner_id' => $agent->id]);
    photo($property);
    $waiting = photo($property, ['processed_at' => null, 'perceptual_hash' => null, 'sharpness' => null, 'width' => null]);
    $draft = draftFor($agent, $property);

    $this->actingAs($agent)->postJson("/api/v1/listings/{$draft->uuid}/publish")
        ->assertUnprocessable()
        ->assertJsonPath('code', 'LISTING_PHOTOS_PROCESSING')
        ->assertJsonPath('meta.photos', [['id' => $waiting->uuid, 'problem' => 'processing', 'duplicate_of' => null]]);

    expect($draft->refresh()->status)->toBe(MarketActivityStatus::DRAFT);

    $waiting->forceFill(['processed_at' => now(), 'width' => 1600])->save();

    expect(publish($draft)->status)->toBe(MarketActivityStatus::ACTIVE);
})->with(['quality checks on' => true, 'quality checks off' => false]);

it('lists every photo to fix, not only the first', function () {
    $agent = gateAgent();
    $property = Property::factory()->create(['owner_id' => $agent->id]);
    $first = photo($property);
    $copy = photo($property);
    $small = photo($property, ['width' => 320, 'height' => 240, 'perceptual_hash' => '0f0f0f0ff0f0f0f0']);
    $draft = draftFor($agent, $property);

    $this->actingAs($agent)->postJson("/api/v1/listings/{$draft->uuid}/publish")
        ->assertUnprocessable()
        ->assertJsonPath('code', 'LISTING_PHOTO_TOO_SMALL')
        ->assertJsonPath('meta.photos', [
            ['id' => $copy->uuid, 'problem' => 'duplicate', 'duplicate_of' => $first->uuid],
            ['id' => $small->uuid, 'problem' => 'too_small', 'duplicate_of' => null],
        ]);
});

it('has no quality objection to a listing with no photos', function () {
    $agent = gateAgent();
    $property = Property::factory()->create(['owner_id' => $agent->id]);

    expect(publish(draftFor($agent, $property))->status)->toBe(MarketActivityStatus::ACTIVE);
});

it('ignores video when judging photo quality', function () {
    $agent = gateAgent();
    $property = Property::factory()->create(['owner_id' => $agent->id]);
    photo($property);
    $property->media()->create([
        'type' => 'video', 'url' => 'v.mp4', 'mime_type' => 'video/mp4',
        'size' => 999, 'is_primary' => false, 'order' => 5,
    ]);

    expect(publish(draftFor($agent, $property))->status)->toBe(MarketActivityStatus::ACTIVE);
});

it('names the offending photo so the agent can act on it', function () {
    $agent = gateAgent();
    $property = Property::factory()->create(['owner_id' => $agent->id]);
    photo($property);
    $bad = photo($property, ['width' => 200, 'height' => 150, 'perceptual_hash' => 'aaaaaaaabbbbbbbb']);

    try {
        publish(draftFor($agent, $property));
        $this->fail('Expected the gate to refuse.');
    } catch (BusinessRuleException $e) {
        expect($e->getMessage())->toContain($bad->uuid);
    }
});

it('can be switched off entirely', function () {
    config(['media.gates.enabled' => false]);

    $agent = gateAgent();
    $property = Property::factory()->create(['owner_id' => $agent->id]);
    photo($property, ['width' => 100, 'height' => 80, 'sharpness' => 0.5]);

    expect(publish(draftFor($agent, $property))->status)->toBe(MarketActivityStatus::ACTIVE);
});

it('gives near-identical images near-identical hashes', function () {
    $signature = app(ImageSignature::class);

    $a = imagePath(600, 450, 'a.jpg');
    $b = imagePath(300, 225, 'b.jpg');

    $hashA = $signature->perceptualHash($a);
    $hashB = $signature->perceptualHash($b);

    expect(ImageSignature::distance($hashA, $hashB))->toBeLessThanOrEqual(8);
});

it('gives clearly different images clearly different hashes', function () {
    $signature = app(ImageSignature::class);

    $flat = imagePath(400, 300, 'flat.jpg');
    $striped = imagePath(400, 300, 'striped.jpg', striped: true);

    expect(ImageSignature::distance(
        $signature->perceptualHash($flat),
        $signature->perceptualHash($striped),
    ))->toBeGreaterThan(8);
});

it('scores a blurred image lower than a sharp one', function () {
    $signature = app(ImageSignature::class);

    $sharp = $signature->sharpness(imagePath(400, 300, 'sharp.jpg', striped: true));
    $flat = $signature->sharpness(imagePath(400, 300, 'flat.jpg'));

    expect($sharp)->toBeGreaterThan($flat);
});

function imagePath(int $w, int $h, string $name, bool $striped = false): string
{
    $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.uniqid('sig_', true).$name;

    $im = imagecreatetruecolor($w, $h);
    $dark = imagecolorallocate($im, 20, 30, 40);
    $light = imagecolorallocate($im, 230, 220, 210);
    imagefill($im, 0, 0, $dark);

    if ($striped) {
        for ($x = 0; $x < $w; $x += 20) {
            imagefilledrectangle($im, $x, 0, $x + 9, $h, $light);
        }
    }

    imagejpeg($im, $path, 92);
    imagedestroy($im);

    return $path;
}
