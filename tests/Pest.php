<?php

declare(strict_types=1);

use App\Services\Media\ImageProcessor;
use Database\Seeders\CountryCurrencyGatewaySeeder;
use Database\Seeders\CountrySeeder;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\NotificationTypeSeeder;
use Database\Seeders\PaymentGatewaySeeder;
use Database\Seeders\PlanSeeder;
use Database\Seeders\PlatformSettingSeeder;
use Database\Seeders\PromotionalCampaignSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature');

function indexDefinitionsFor(string $table): array
{
    return array_map(
        fn (object $row): string => $row->indexdef,
        DB::select('SELECT indexdef FROM pg_indexes WHERE tablename = ?', [$table]),
    );
}

function fakeImageProcessor(): void
{
    app()->instance(ImageProcessor::class, new class implements ImageProcessor
    {
        public function dimensions(string $path): array
        {
            [$width, $height] = getimagesize($path) ?: [0, 0];

            return ['width' => $width, 'height' => $height];
        }

        public function encode(string $path, int $width, string $format, int $quality): string
        {
            return "{$format}@{$width}";
        }

        public function stripMetadata(string $path, int $quality): string
        {
            return 'original';
        }
    });
}

function registrationFor(string $email): array
{
    return ['first_name' => 'Aïcha', 'last_name' => 'Mbarga', 'email' => $email,
        'password' => 'Password123!', 'password_confirmation' => 'Password123!'];
}

pest()->beforeEach(function () {
    $usesRefreshDatabase = in_array(
        RefreshDatabase::class,
        class_uses_recursive(static::class),
        true,
    );

    if (! $usesRefreshDatabase) {
        return;
    }

    $this->seed([
        CurrencySeeder::class,
        CountrySeeder::class,
        PaymentGatewaySeeder::class,
        CountryCurrencyGatewaySeeder::class,
        FeatureSeeder::class,
        PlanSeeder::class,
        PromotionalCampaignSeeder::class,
        NotificationTypeSeeder::class,
        PlatformSettingSeeder::class,
    ]);

    Cache::flush();
})->in('Feature');
