<?php

declare(strict_types=1);

use App\Enums\AgreementDocument;
use App\Enums\MarketActivityStatus;
use App\Enums\ReportReason;
use App\Enums\ReportStatus;
use App\Enums\VerificationAction;
use App\Models\Conversation;
use App\Models\IdentityVerification;
use App\Models\MarketActivity;
use App\Models\Media;
use App\Models\Message;
use App\Models\PaymentTransaction;
use App\Models\Plan;
use App\Models\Property;
use App\Models\Report;
use App\Models\SavedListing;
use App\Models\SavedSearchAlert;
use App\Models\SearchPreference;
use App\Models\User;
use App\Models\VerificationAuditLog;
use App\Models\Visit;
use App\Services\Agreement\AgreementService;
use App\Services\Chat\ChatService;
use App\Services\Listing\ListingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2027-03-01 01:30:00');
    Storage::fake('local');
    Storage::fake('public');

    config([
        'retention.enabled' => true,
        'retention.days' => [
            'identity_photos' => 30,
            'deleted' => 20,
            'visit_positions' => 90,
            'chat' => 700,
            'notifications' => 365,
            'identity_log_ips' => 300,
            'payments' => 3653,
        ],
    ]);
});

function eraseExpired(array $options = [])
{
    return test()->artisan('data:erase-expired', $options);
}

function reviewedIdentity(int $daysAgo, string $state = 'approved'): IdentityVerification
{
    $verification = IdentityVerification::factory()->{$state}()->create([
        'document_path' => 'verifications/'.Str::uuid().'.jpg',
        'document_back_path' => 'verifications/'.Str::uuid().'.jpg',
        'selfie_path' => 'verifications/'.Str::uuid().'.jpg',
        'reviewed_at' => $state === 'pending' ? null : now()->subDays($daysAgo),
        'created_at' => now()->subDays($daysAgo),
    ]);

    foreach (['document_path', 'document_back_path', 'selfie_path'] as $path) {
        Storage::disk('local')->put($verification->{$path}, 'photo');
    }

    return $verification;
}

function identityFiles(IdentityVerification $verification): int
{
    return collect([$verification->document_path, $verification->document_back_path, $verification->selfie_path])
        ->filter(fn (string $path): bool => Storage::disk('local')->exists($path))->count();
}

function messageWithFile(array $attributes = []): Message
{
    $path = 'chat/'.Str::uuid().'.jpg';
    Storage::disk('local')->put($path, 'file');

    return Message::factory()->image()->create(['file_path' => $path, ...$attributes]);
}

function conversationLastUsed(int $daysAgo, array $attributes = []): Conversation
{
    $conversation = Conversation::factory()->withParticipants()->create($attributes);
    messageWithFile(['conversation_id' => $conversation->id]);
    DB::table('conversations')->where('id', $conversation->id)->update(['updated_at' => now()->subDays($daysAgo)]);

    return $conversation;
}

function pendingReportOn(User|MarketActivity $target): Report
{
    return Report::create([
        'reporter_id' => User::factory()->create()->id,
        'reportable_type' => $target::class,
        'reportable_id' => $target->id,
        'reason' => ReportReason::cases()[0],
        'status' => ReportStatus::PENDING,
    ]);
}

it('erases identity photos once their period is over, and keeps the decision', function (string $state) {
    $expired = reviewedIdentity(30, $state);
    $recent = reviewedIdentity(29, $state);
    $waiting = reviewedIdentity(400, 'pending');

    eraseExpired()->assertSuccessful();

    expect(identityFiles($expired))->toBe(0)
        ->and(identityFiles($recent))->toBe(3)
        ->and(identityFiles($waiting))->toBe(3)
        ->and($expired->fresh())
        ->document_path->toBeNull()
        ->document_back_path->toBeNull()
        ->selfie_path->toBeNull()
        ->status->value->toBe($state)
        ->document_number_hash->toBe($expired->document_number_hash);
})->with(['approved', 'rejected']);

it('finishes the erasing after a withdrawal whose own job never ran', function () {
    Queue::fake();
    $verification = reviewedIdentity(1);
    app(AgreementService::class)->withdraw($verification->user, AgreementDocument::IDENTITY);
    expect(identityFiles($verification))->toBe(3);

    eraseExpired()->assertSuccessful();

    expect(identityFiles($verification))->toBe(0)->and($verification->fresh()->selfie_path)->toBeNull();
});

it('keeps identity photos when another agreement is taken back', function () {
    $verification = reviewedIdentity(1);

    app(AgreementService::class)->withdraw($verification->user, AgreementDocument::PRIVACY);

    expect(identityFiles($verification))->toBe(3)->and($verification->fresh()->photos_due_at)->toBeNull();
});

it('keeps pointing to an identity photo it could not erase, and goes on with the others', function () {
    $stuck = reviewedIdentity(40);
    $other = reviewedIdentity(40);
    $real = Storage::disk('local');
    $disk = Mockery::mock($real);
    $disk->shouldReceive('delete')->andReturnUsing(fn (array $paths): bool => in_array($stuck->selfie_path, $paths, true) ? false : $real->delete($paths));
    Storage::set('local', $disk);

    eraseExpired()->assertFailed();

    expect($stuck->fresh()->selfie_path)->toBe($stuck->selfie_path)
        ->and($other->fresh()->selfie_path)->toBeNull();
});

it('erases a message someone deleted, with its file, after the period', function () {
    $expired = messageWithFile(['deleted_at' => now()->subDays(20)]);
    $recent = messageWithFile(['deleted_at' => now()->subDays(19)]);
    $kept = messageWithFile(['created_at' => now()->subDays(500)]);

    eraseExpired()->assertSuccessful();

    expect(Message::withTrashed()->orderBy('id')->pluck('id')->all())->toBe([$recent->id, $kept->id]);
    Storage::disk('local')->assertMissing($expired->file_path)->assertExists([$recent->file_path, $kept->file_path]);
});

it('erases a conversation nobody has used for the whole period', function () {
    $old = conversationLastUsed(700);
    $recent = conversationLastUsed(699);

    eraseExpired()->assertSuccessful();

    expect(Conversation::withTrashed()->pluck('id')->all())->toBe([$recent->id])
        ->and(Message::withTrashed()->pluck('conversation_id')->all())->toBe([$recent->id])
        ->and(DB::table('conversation_participants')->where('conversation_id', $old->id)->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles('chat'))->toHaveCount(1);
});

it('keeps chat as evidence while a dispute or a report is open', function (Closure $open, Closure $close) {
    $conversation = conversationLastUsed(800, ['visit_id' => Visit::factory()->create(['status' => 'completed'])->id, 'market_activity_id' => MarketActivity::factory()->create()->id]);
    $deleted = messageWithFile(['conversation_id' => $conversation->id, 'deleted_at' => now()->subDays(100)]);
    $open($conversation);

    eraseExpired()->assertSuccessful();

    expect($conversation->fresh())->not->toBeNull()
        ->and(Message::withTrashed()->whereKey($deleted->id)->exists())->toBeTrue();

    $close($conversation);
    eraseExpired()->assertSuccessful();

    expect(Conversation::withTrashed()->count())->toBe(0)->and(Message::withTrashed()->count())->toBe(0);
})->with([
    'disputed visit' => [
        fn (Conversation $conversation) => $conversation->visit->update(['status' => 'disputed']),
        fn (Conversation $conversation) => $conversation->visit->update(['status' => 'completed']),
    ],
    'disputed visit to the listing of the chat' => [
        fn (Conversation $conversation) => Visit::factory()->create(['market_activity_id' => $conversation->market_activity_id, 'status' => 'disputed']),
        fn () => Visit::query()->update(['status' => 'completed']),
    ],
    'reported person' => [
        fn (Conversation $conversation) => pendingReportOn(User::findOrFail($conversation->participants->last()->user_id)),
        fn () => Report::query()->update(['status' => 'dismissed']),
    ],
    'reported listing' => [
        fn (Conversation $conversation) => pendingReportOn($conversation->marketActivity),
        fn () => Report::query()->update(['status' => 'upheld']),
    ],
    'reported listing of the visit' => [
        fn (Conversation $conversation) => pendingReportOn(MarketActivity::findOrFail($conversation->visit->market_activity_id)),
        fn () => Report::query()->update(['status' => 'upheld']),
    ],
]);

it('erases the files of messages already deleted with their conversation', function () {
    $conversation = conversationLastUsed(700);
    messageWithFile(['conversation_id' => $conversation->id, 'deleted_at' => now()->subDay()]);

    eraseExpired()->assertSuccessful();

    expect(Storage::disk('local')->allFiles('chat'))->toBe([]);
});

it('finishes withdrawing a waiting identity request', function () {
    Queue::fake();
    $waiting = reviewedIdentity(1, 'pending');
    $approved = reviewedIdentity(1);
    app(AgreementService::class)->withdraw($waiting->user, AgreementDocument::IDENTITY);

    eraseExpired()->assertSuccessful();
    expect(identityFiles($waiting))->toBe(0)
        ->and(IdentityVerification::onlyTrashed()->sole()->selfie_path)->toBeNull();

    $this->travel(19)->days();
    eraseExpired()->assertSuccessful();
    expect(IdentityVerification::onlyTrashed()->count())->toBe(1);

    $this->travel(1)->days();
    eraseExpired()->assertSuccessful();
    expect(IdentityVerification::withTrashed()->pluck('id')->all())->toBe([$approved->id])
        ->and(VerificationAuditLog::count())->toBe(0);
});

it('keeps a property whose photo could not be erased yet', function () {
    $property = Property::factory()->create(['deleted_at' => now()->subDays(50)]);
    $photo = Media::factory()->create(['mediable_type' => Property::class, 'mediable_id' => $property->id]);
    Media::deleting(fn (): never => throw new RuntimeException('refused'));

    eraseExpired()->assertFailed();

    expect(Property::withTrashed()->whereKey($property->id)->exists())->toBeTrue()
        ->and(Media::whereKey($photo->id)->exists())->toBeTrue();
});

it('counts in a dry run the properties whose photos and listings go first', function () {
    $listing = MarketActivity::factory()->create(['status' => 'draft']);
    Media::factory()->create(['mediable_type' => Property::class, 'mediable_id' => $listing->property_id]);
    $visited = MarketActivity::factory()->create(['status' => 'draft']);
    Visit::factory()->create(['market_activity_id' => $visited->id, 'deleted_at' => now()]);
    MarketActivity::query()->update(['deleted_at' => now()->subDays(50)]);
    Property::query()->update(['deleted_at' => now()->subDays(50)]);

    eraseExpired(['--dry-run' => true])->expectsOutput('deleted properties: 1')->assertSuccessful();
    eraseExpired()->assertSuccessful();

    expect(Property::withTrashed()->pluck('id')->all())->toBe([$visited->property_id]);
});

it('keeps the photos of a listing while a visit to it is disputed', function () {
    $listing = MarketActivity::factory()->create(['status' => 'draft']);
    $visit = Visit::factory()->create(['market_activity_id' => $listing->id, 'status' => 'disputed']);
    $photo = Media::factory()->create(['mediable_type' => Property::class, 'mediable_id' => $listing->property_id]);
    MarketActivity::query()->update(['deleted_at' => now()->subDays(50)]);
    Property::query()->update(['deleted_at' => now()->subDays(50)]);

    eraseExpired()->assertSuccessful();
    expect(Media::whereKey($photo->id)->exists())->toBeTrue();

    $visit->update(['status' => 'completed']);
    eraseExpired()->assertSuccessful();
    expect(Media::whereKey($photo->id)->exists())->toBeFalse();
});

it('reads a mistyped setting as invalid, never as a short period or as on', function (string $days, string $switch) {
    $saved = [$_ENV, $_SERVER];

    foreach (['RETENTION_PAYMENT_DAYS' => $days, 'RETENTION_ENABLED' => $switch] as $name => $value) {
        $_ENV[$name] = $_SERVER[$name] = $value;
    }

    $config = require config_path('retention.php');
    [$_ENV, $_SERVER] = $saved;

    expect($config['enabled'])->toBeFalse();
    config(['retention.days' => $config['days']]);
    $payment = PaymentTransaction::factory()->create(['plan_id' => Plan::factory()->forAgents(7)->create()->id, 'created_at' => now()->subDays(20)]);

    eraseExpired()->expectsOutputToContain('payments')->assertFailed();

    expect($payment->fresh())->not->toBeNull();
})->with([
    ['3 653', 'off'], ['3,653', 'no'], ['10 years', '0'], ['', ''],
]);

it('refuses to run when a period is missing', function () {
    config(['retention.days' => ['chat' => 700]]);

    eraseExpired()->expectsOutputToContain('identity_photos')->assertFailed();
});

it('locks a conversation and a favourite before using them again', function () {
    $conversation = Conversation::factory()->withParticipants()->create();
    $sender = User::findOrFail($conversation->participants->first()->user_id);
    $user = User::factory()->create();
    $listing = MarketActivity::factory()->create();
    SavedListing::factory()->create(['user_id' => $user->id, 'market_activity_id' => $listing->id, 'deleted_at' => now()->subDays(50)]);

    $locked = [];
    DB::listen(function ($query) use (&$locked): void {
        foreach (['conversations', 'saved_listings'] as $table) {
            if (str_contains($query->sql, "from \"{$table}\"") && str_contains($query->sql, 'for update')) {
                $locked[$table] = DB::transactionLevel();
            }
        }
    });
    $outside = DB::transactionLevel();

    app(ChatService::class)->sendMessage($conversation, $sender, ['type' => 'text', 'body' => 'Bonjour']);
    app(ListingService::class)->saveListing($user, $listing);

    expect($locked)->toEqual(['conversations' => $outside + 1, 'saved_listings' => $outside + 1])
        ->and(SavedListing::where('user_id', $user->id)->count())->toBe(1);
});

it('deletes the drafts left by properties deleted before', function () {
    $drafts = MarketActivity::factory()->count(2)->create(['status' => 'draft']);
    Property::whereKey($drafts[0]->property_id)->update(['deleted_at' => now()->subDays(400)]);

    (require database_path('migrations/2026_12_27_100200_delete_listings_of_deleted_properties.php'))->up();

    expect(MarketActivity::pluck('id')->all())->toBe([$drafts[1]->id])
        ->and(MarketActivity::onlyTrashed()->sole()->deleted_at->isToday())->toBeTrue();
});

it('really erases deleted listings, properties and their photos', function () {
    $property = Property::factory()->create();
    $listing = MarketActivity::factory()->create(['property_id' => $property->id, 'user_id' => $property->owner_id, 'status' => MarketActivityStatus::DRAFT]);
    SavedListing::factory()->create(['market_activity_id' => $listing->id]);
    $photo = Media::factory()->create(['mediable_type' => Property::class, 'mediable_id' => $property->id]);
    Storage::disk('local')->put($photo->url, 'photo');
    $kept = Property::factory()->create(['deleted_at' => now()->subDays(19)]);
    $live = MarketActivity::factory()->create();
    $keptPhotos = collect([$kept->id, $live->property_id])->map(fn (int $id): int => Media::factory()->create(['mediable_type' => Property::class, 'mediable_id' => $id])->id);

    MarketActivity::whereKey($listing->id)->update(['deleted_at' => now()->subDays(20)]);
    Property::whereKey($property->id)->update(['deleted_at' => now()->subDays(20)]);

    eraseExpired()->assertSuccessful();

    expect(Property::withTrashed()->pluck('id')->all())->toEqualCanonicalizing([$kept->id, $live->property_id])
        ->and(MarketActivity::withTrashed()->pluck('id')->all())->toBe([$live->id])
        ->and(Media::orderBy('id')->pluck('id')->all())->toBe($keptPhotos->all())
        ->and(SavedListing::withTrashed()->count())->toBe(0);
    Storage::disk('local')->assertMissing($photo->url);
});

it('erases favourites and searches a person removed', function () {
    $saved = collect([20, 19, null])->map(fn (?int $days) => SavedListing::factory()->create(['deleted_at' => $days === null ? null : now()->subDays($days)]));
    $searches = collect([20, 19, null])->map(function (?int $days): SearchPreference {
        $search = SearchPreference::factory()->create(['deleted_at' => $days === null ? null : now()->subDays($days)]);
        SavedSearchAlert::factory()->create(['user_id' => $search->user_id, 'search_preference_id' => $search->id]);

        return $search;
    });

    eraseExpired()->assertSuccessful();

    expect(SavedListing::withTrashed()->orderBy('id')->pluck('id')->all())->toBe([$saved[1]->id, $saved[2]->id])
        ->and(SearchPreference::withTrashed()->orderBy('id')->pluck('id')->all())->toBe([$searches[1]->id, $searches[2]->id])
        ->and(SavedSearchAlert::withTrashed()->count())->toBe(2);
});

it('keeps a deleted listing that visits or an open report still need, but not its photos', function () {
    $visited = MarketActivity::factory()->create(['status' => MarketActivityStatus::DRAFT]);
    Visit::factory()->create(['market_activity_id' => $visited->id]);
    $photo = Media::factory()->create(['mediable_type' => Property::class, 'mediable_id' => $visited->property_id]);
    $reported = MarketActivity::factory()->create(['status' => MarketActivityStatus::DRAFT]);
    pendingReportOn($reported);
    $evidence = Media::factory()->create(['mediable_type' => Property::class, 'mediable_id' => $reported->property_id]);

    MarketActivity::query()->update(['deleted_at' => now()->subDays(50)]);
    Property::query()->update(['deleted_at' => now()->subDays(50)]);

    eraseExpired()->assertSuccessful();

    expect(MarketActivity::withTrashed()->count())->toBe(2)
        ->and(Property::withTrashed()->count())->toBe(2)
        ->and(Media::pluck('id')->all())->toBe([$evidence->id]);
});

it('erases positions, addresses, notifications and payments at the end of their own period', function () {
    $position = ['renter_latitude' => 4.05, 'renter_longitude' => 9.7, 'agent_latitude' => 4.05, 'agent_longitude' => 9.7];
    $oldVisit = Visit::factory()->create(['status' => 'completed', 'scheduled_at' => now()->subDays(90), ...$position]);
    $newVisit = Visit::factory()->create(['status' => 'completed', 'scheduled_at' => now()->subDays(89), ...$position]);
    $disputed = Visit::factory()->create(['status' => 'disputed', 'scheduled_at' => now()->subDays(200), ...$position]);

    $identity = IdentityVerification::factory()->create();
    $logs = collect([300, 299])->map(function (int $days) use ($identity): VerificationAuditLog {
        $log = VerificationAuditLog::create(['verification_id' => $identity->id, 'action' => VerificationAction::SUBMITTED, 'ip_address' => '10.0.0.1']);
        DB::table('verification_audit_logs')->where('id', $log->id)->update(['created_at' => now()->subDays($days)]);

        return $log;
    });

    $user = User::factory()->create();
    foreach ([365, 364] as $days) {
        DB::table('notifications')->insert(['id' => (string) Str::uuid(), 'type' => "days-{$days}", 'notifiable_type' => User::class, 'notifiable_id' => $user->id, 'data' => '{}', 'created_at' => now()->subDays($days), 'updated_at' => now()]);
    }

    $plan = Plan::factory()->forAgents(7)->create();
    $payments = collect([3653, 3652])->map(fn (int $days): PaymentTransaction => PaymentTransaction::factory()->create(['plan_id' => $plan->id, 'created_at' => now()->subDays($days)]));

    eraseExpired()->assertSuccessful();

    foreach (array_keys($position) as $column) {
        expect($oldVisit->fresh()->{$column})->toBeNull()
            ->and($newVisit->fresh()->{$column})->not->toBeNull()
            ->and($disputed->fresh()->{$column})->not->toBeNull();
    }

    expect($logs[0]->fresh()->ip_address)->toBeNull()
        ->and($logs[1]->fresh()->ip_address)->toBe('10.0.0.1')
        ->and(DB::table('notifications')->pluck('type')->all())->toBe(['days-364'])
        ->and(PaymentTransaction::pluck('id')->all())->toBe([$payments[1]->id]);
});

it('only counts during a dry run, even when the task is switched off', function () {
    config(['retention.enabled' => false]);
    $expired = reviewedIdentity(40);

    eraseExpired(['--dry-run' => true])->expectsOutputToContain('identity photos: 1')->assertSuccessful();

    expect(identityFiles($expired))->toBe(3)->and($expired->fresh()->selfie_path)->not->toBeNull();
});

it('erases nothing while the task is switched off', function () {
    config(['retention.enabled' => false]);
    $expired = reviewedIdentity(40);

    eraseExpired()->assertSuccessful();

    expect(identityFiles($expired))->toBe(3);
});

it('refuses to run with a period below one day', function (mixed $days) {
    config(['retention.days.chat' => $days]);
    $expired = reviewedIdentity(40);

    eraseExpired()->expectsOutputToContain('chat')->assertFailed();

    expect(identityFiles($expired))->toBe(3);
})->with([0, -5]);

it('does not erase a conversation used again just before its turn', function () {
    $conversation = conversationLastUsed(800);
    $done = false;

    DB::listen(function ($query) use ($conversation, &$done): void {
        if (! $done && str_starts_with($query->sql, 'select * from "conversations"') && ! str_contains($query->sql, 'for update')) {
            $done = true;
            DB::table('conversations')->where('id', $conversation->id)->update(['updated_at' => now()]);
        }
    });

    eraseExpired()->assertSuccessful();

    expect($done)->toBeTrue()->and(Conversation::whereKey($conversation->id)->exists())->toBeTrue();
});
