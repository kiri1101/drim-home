<?php

declare(strict_types=1);

use App\Models\Plan;
use App\Models\PromotionalCampaign;
use App\Models\User;
use App\Services\Subscription\PromotionDeliveryService;
use App\Services\Subscription\PromotionService;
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

uses(DatabaseMigrations::class);

beforeEach(function (): void {
    $this->seed([RoleSeeder::class, CurrencySeeder::class, CountrySeeder::class, FeatureSeeder::class, PlanSeeder::class]);
    Notification::fake();
    config(['database.connections.second' => config('database.connections.'.config('database.default'))]);
    User::factory()->withRole('agent')->create();
    $this->promotion = PromotionalCampaign::factory()->create([
        'type' => 'promotion',
        'plan_id' => Plan::query()->where('slug', 'agent-pro')->value('id'),
        'config' => [],
        'starts_at' => now()->subDay(),
        'ends_at' => now()->addDays(30),
    ]);
});

afterEach(fn () => DB::purge('second'));

function isLockedFor(string $lock, int $promotionId): bool
{
    try {
        DB::connection('second')->transaction(function () use ($lock, $promotionId): void {
            DB::connection('second')->statement("SET LOCAL lock_timeout = '200ms'");
            DB::connection('second')->select("SELECT id FROM promotional_campaigns WHERE id = ? FOR {$lock}", [$promotionId]);
        });
    } catch (QueryException $e) {
        return $e->getCode() === '55P03' ?: throw $e;
    }

    return false;
}

it('lets nobody change a promotion while its plan is being given, moved or stopped', function (string $statement, Closure $work): void {
    app(PromotionDeliveryService::class)->giveNextBatch($this->promotion);
    User::factory()->withRole('agent')->create();
    $seen = [];
    DB::listen(function (QueryExecuted $query) use ($statement, &$seen): void {
        if ($seen === [] && $query->connectionName !== 'second' && str_starts_with($query->sql, $statement)) {
            $seen = ['checked' => true];
            $seen = ['change' => isLockedFor('NO KEY UPDATE', $this->promotion->id), 'reminder' => isLockedFor('KEY SHARE', $this->promotion->id)];
        }
    });

    $work($this->promotion, User::factory()->withRole('admin')->create());

    expect($seen)->toBe(['change' => true, 'reminder' => false]);
})->with([
    'given' => ['insert into "user_grants"', fn (PromotionalCampaign $promotion) => app(PromotionDeliveryService::class)->giveNextBatch($promotion)],
    'checked' => ['select * from "promotional_campaigns"', fn (PromotionalCampaign $promotion, User $admin) => app(PromotionService::class)->stop($promotion, $admin)],
    'stopped' => ['update "user_grants"', fn (PromotionalCampaign $promotion, User $admin) => app(PromotionService::class)->stop($promotion, $admin)],
    'moved' => ['update "user_grants"', fn (PromotionalCampaign $promotion, User $admin) => app(PromotionService::class)->changeLastDay($promotion, now()->addDays(60)->toDateString(), $admin)],
]);

it('does not give a promotion that was stopped after the job was queued', function (): void {
    $queued = PromotionalCampaign::query()->findOrFail($this->promotion->id);
    app(PromotionService::class)->stop($this->promotion, User::factory()->withRole('admin')->create());

    app(PromotionDeliveryService::class)->giveNextBatch($queued);

    expect($queued->grants()->count())->toBe(0);
});
