<?php

declare(strict_types=1);

use App\Enums\MarketActivityStatus;
use App\Jobs\DeletePhotoFiles;
use App\Jobs\ProcessMediaUpload;
use App\Jobs\SettlePhotoFiles;
use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Property;
use App\Models\User;
use App\Services\Listing\ListingService;
use App\Services\Listing\MediaService;
use App\Services\Media\MediaPipeline;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Queue\Connectors\DatabaseConnector;
use Illuminate\Queue\QueueManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToWriteFile;
use Tests\Support\InMemoryBucket;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    config([
        'media.min_photos_to_publish' => 0,
        'media.disks.uploads' => 'r2_private',
        'media.disks.originals' => 'r2_private',
        'media.disks.derivatives' => 'r2_public',
    ]);
    $this->private = InMemoryBucket::mount('r2_private');
    $this->public = InMemoryBucket::mount('r2_public');
    Queue::fake();

    $this->agent = User::factory()->withRole('agent')->publishingEnabled()->create();
    $this->property = Property::factory()->create(['owner_id' => $this->agent->id]);
    $this->listing = MarketActivity::factory()->active()->create([
        'user_id' => $this->agent->id,
        'property_id' => $this->property->id,
    ]);
    $this->photo = storedPhotoOf($this->property);
});

function storedPhotoOf(Property $property): Media
{
    $photo = Media::factory()->create([
        'mediable_type' => Property::class,
        'mediable_id' => $property->id,
        'type' => 'image',
        'url' => '',
    ]);
    $photo->forceFill(['processed_at' => now(), 'width' => 1600, 'height' => 1200])->save();

    foreach (config('media.widths') as $width) {
        foreach (config('media.formats') as $format) {
            Storage::disk('r2_public')->put(MediaPipeline::variantPath($photo, $width, $format), "{$width}.{$format}");
        }
    }

    return $photo->fresh();
}

function settle(Media $photo): void
{
    app()->call([new SettlePhotoFiles($photo->fresh()), 'handle']);
}

function republish(MarketActivity $listing): void
{
    $listing->fresh()->update(['status' => MarketActivityStatus::DRAFT->value]);
    app(ListingService::class)->publish($listing->fresh());
}

function runThroughGuard(object $job): bool
{
    $ran = false;
    $job->middleware()[0]->handle($job, function () use (&$ran): void {
        $ran = true;
    });

    return $ran;
}

it('hides a photo at once and leaves its files to a job', function (): void {
    $this->public->requests = $this->private->requests = 0;

    app(ListingService::class)->archive($this->listing);

    expect($this->public->requests + $this->private->requests)->toBe(0)
        ->and($this->photo->fresh()->concealed_at)->not->toBeNull()
        ->and($this->photo->fresh()->files_pending_since)->not->toBeNull()
        ->and($this->photo->fresh()->variantUrls())->toBe([]);
    Queue::assertPushedTimes(SettlePhotoFiles::class, 1);

    settle($this->photo);

    expect($this->public->paths())->toBe([])
        ->and($this->private->paths())->toHaveCount(6)
        ->and($this->photo->fresh()->files_pending_since)->toBeNull();
});

it('gives visitors the address of a photo only once its files are public', function (): void {
    app(ListingService::class)->archive($this->listing);
    settle($this->photo);

    republish($this->listing);

    expect($this->photo->fresh()->variantUrls())->toBe([])
        ->and($this->photo->fresh()->files_pending_since)->not->toBeNull();

    settle($this->photo);

    expect($this->photo->fresh()->variantUrls())->toHaveCount(6)
        ->and($this->public->objects["m/{$this->photo->uuid}/800.webp"])->toBe('800.webp')
        ->and($this->private->paths())->toBe([]);
});

it('keeps a photo marked as waiting until every file has moved', function (): void {
    app(ListingService::class)->archive($this->listing);
    $this->private->writesAllowed = 2;

    expect(fn () => settle($this->photo))->toThrow(UnableToWriteFile::class);
    expect($this->photo->fresh()->files_pending_since)->not->toBeNull()
        ->and($this->public->paths())->toHaveCount(4);

    $this->private->writesAllowed = PHP_INT_MAX;
    settle($this->photo);

    expect($this->public->paths())->toBe([])
        ->and($this->private->paths())->toHaveCount(6)
        ->and($this->photo->fresh()->files_pending_since)->toBeNull();
});

it('ends visible when the listing goes live again while its files are being hidden', function (): void {
    app(ListingService::class)->archive($this->listing);
    $this->private->beforeWrite = fn () => republish($this->listing);

    settle($this->photo);

    expect($this->photo->fresh()->files_pending_since)->not->toBeNull();

    settle($this->photo);

    expect($this->public->paths())->toHaveCount(6)
        ->and($this->photo->fresh()->concealed_at)->toBeNull()
        ->and($this->photo->fresh()->files_pending_since)->toBeNull();
});

it('ends hidden when the listing is archived again while its files are being shown', function (): void {
    app(ListingService::class)->archive($this->listing);
    settle($this->photo);
    republish($this->listing);
    $this->public->beforeWrite = fn () => app(ListingService::class)->archive($this->listing->fresh());

    settle($this->photo);

    expect($this->photo->fresh()->concealed_at)->not->toBeNull()
        ->and($this->photo->fresh()->files_pending_since)->not->toBeNull();

    settle($this->photo);

    expect($this->public->paths())->toBe([])
        ->and($this->photo->fresh()->files_pending_since)->toBeNull();
});

it('stays marked as waiting when a job that lost its lock overtook another one', function (): void {
    app(ListingService::class)->archive($this->listing);
    $this->private->beforeWrite = function (): void {
        republish($this->listing);
        settle($this->photo);
    };

    settle($this->photo);

    expect($this->photo->fresh()->files_pending_since)->not->toBeNull();
    settle($this->photo);

    expect($this->public->paths())->toHaveCount(6)
        ->and($this->private->paths())->toBe([])
        ->and($this->photo->fresh()->variantUrls())->toHaveCount(6);
});

it('asks again for hidden files while the previous request to show them is still open', function (): void {
    app(ListingService::class)->archive($this->listing);
    settle($this->photo);
    republish($this->listing);

    app(ListingService::class)->archive($this->listing->fresh());

    Queue::assertPushedTimes(SettlePhotoFiles::class, 3);
});

it('is hidden by a real worker after a first attempt that failed', function (): void {
    Queue::swap(new QueueManager(app()));
    app()->instance('queue', Queue::getFacadeRoot());
    app('queue')->addConnector('database', fn () => new DatabaseConnector(app('db')));
    config(['queue.default' => 'database']);
    $work = fn () => $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--sleep' => 0])->run();

    app(ListingService::class)->archive($this->listing);
    $this->private->writesAllowed = 0;
    $work();

    expect($this->public->paths())->toHaveCount(6)
        ->and(DB::table('jobs')->count())->toBe(1);

    $this->private->writesAllowed = PHP_INT_MAX;
    $this->travel(config('media.jobs.settle_backoff')[0] + 1)->seconds();
    $work();

    expect($this->public->paths())->toBe([])
        ->and($this->photo->fresh()->files_pending_since)->toBeNull()
        ->and(DB::table('jobs')->count() + DB::table('failed_jobs')->count())->toBe(0);
});

it('sends out again only the photos that have waited too long', function (): void {
    config(['media.jobs.stale_after_minutes' => 30]);
    $recent = storedPhotoOf($this->property);
    $settled = storedPhotoOf($this->property);
    $this->photo->forceFill(['files_pending_since' => now()->subMinutes(31)])->save();
    $recent->forceFill(['files_pending_since' => now()->subMinutes(29)])->save();

    $this->artisan('media:settle-files')->assertSuccessful();

    Queue::assertPushedTimes(SettlePhotoFiles::class, 1);
    Queue::assertPushed(SettlePhotoFiles::class, fn (SettlePhotoFiles $job): bool => $job->media->is($this->photo));
});

it('deletes a photo at once and its files in a job that can run again', function (): void {
    $this->photo->forceFill(['concealed_at' => now()])->save();
    $this->listing->update(['status' => MarketActivityStatus::ARCHIVED->value]);
    $other = storedPhotoOf($this->property);
    $this->private->objects["concealed/m/{$this->photo->uuid}/400.jpg"] = 'x';
    $this->private->objects["originals/{$this->photo->uuid}.jpg"] = 'x';
    $this->public->refusesDeletes = true;

    app(MediaService::class)->delete($this->photo);

    expect(Media::query()->whereKey($this->photo->id)->exists())->toBeFalse();
    $job = Queue::pushed(DeletePhotoFiles::class)->sole();
    expect(fn () => app()->call([$job, 'handle']))->toThrow(Exception::class);

    $this->public->refusesDeletes = false;
    app()->call([$job, 'handle']);

    expect($this->private->paths())->toBe([])
        ->and($this->public->paths())->toHaveCount(6)
        ->each->toStartWith("m/{$other->uuid}/");
});

it('lets only one job at a time touch the files of a photo', function (): void {
    $jobs = fn (Media $photo): array => [
        new ProcessMediaUpload($photo),
        new SettlePhotoFiles($photo),
        new DeletePhotoFiles($photo->uuid, []),
    ];
    $other = storedPhotoOf($this->property);

    foreach ($jobs($this->photo) as $running) {
        $running->middleware()[0]->handle($running, function () use ($jobs, $other): void {
            foreach ($jobs($this->photo) as $second) {
                $second->withFakeQueueInteractions();
                expect(runThroughGuard($second))->toBeFalse();
                $second->assertReleased(config('media.jobs.lock_wait_seconds'));
            }

            foreach ($jobs($other) as $elsewhere) {
                expect(runThroughGuard($elsewhere))->toBeTrue();
            }
        });
        expect(runThroughGuard($running))->toBeTrue();
    }
});

it('publishes no size of a photo hidden after its job was loaded', function (): void {
    $this->private->objects["originals/{$this->photo->uuid}.jpg"] = UploadedFile::fake()->image('room.jpg', 1200, 900)->getContent();
    $this->photo->forceFill(['original_path' => "originals/{$this->photo->uuid}.jpg"])->save();
    $job = new ProcessMediaUpload($this->photo->fresh());
    app(ListingService::class)->archive($this->listing);
    settle($this->photo);

    app()->call([$job, 'handle']);

    expect($this->public->paths())->toBe([]);
});

it('leaves no file for a photo deleted before its job ran', function (): void {
    $upload = UploadedFile::fake()->image('room.jpg', 1200, 900);
    $photo = app(MediaService::class)->uploadForProperty(Property::factory()->create(), [$upload])[0];
    $job = new ProcessMediaUpload($photo);
    Media::query()->whereKey($photo->id)->delete();
    $before = $this->public->paths();

    app()->call([$job, 'handle']);

    expect($this->public->paths())->toBe($before)
        ->and($this->private->paths())->toBe([]);
});

it('removes temporary copies that a killed worker left behind', function (): void {
    $upload = UploadedFile::fake()->image('room.jpg', 1200, 900);
    $photo = app(MediaService::class)->uploadForProperty(Property::factory()->create(), [$upload])[0];
    $abandoned = tempnam(sys_get_temp_dir(), 'media-');
    $inUse = tempnam(sys_get_temp_dir(), 'media-');
    touch($abandoned, now()->subSeconds(config('media.jobs.lock_seconds') + 5)->timestamp);

    app(MediaPipeline::class)->process($photo);
    clearstatcache();

    expect(file_exists($abandoned))->toBeFalse()
        ->and(file_exists($inUse))->toBeTrue();
    unlink($inUse);
});

it('stores a file over 16 MB in parts, and each photo size with its own type', function (): void {
    $path = tempnam(sys_get_temp_dir(), 'big');
    file_put_contents($path, "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom".random_bytes(17 * 1024 * 1024));
    $video = app(MediaService::class)->uploadForProperty(
        Property::factory()->create(),
        [new UploadedFile($path, 'tour.mp4', 'video/mp4', null, true)],
    )[0];

    expect(md5($this->private->objects[$video->url]))->toBe(md5_file($path))
        ->and($this->private->acls[$video->url])->toBe('private')
        ->and($this->public->types["m/{$this->photo->uuid}/400.webp"])->toBe('image/webp')
        ->and($this->public->types["m/{$this->photo->uuid}/400.jpg"])->toBe('image/jpeg');
});
