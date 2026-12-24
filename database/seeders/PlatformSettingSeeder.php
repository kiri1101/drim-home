<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\SettingValueType;
use App\Models\PlatformSetting;
use Illuminate\Database\Seeder;

class PlatformSettingSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            [
                'key' => 'subscription.grace_days',
                'value_type' => SettingValueType::Integer,
                'description' => 'Days after a plan/grant expires that feature access continues (soft paywall) before hard-lock.',
            ],
            [
                'key' => 'visits.confirmation_grace_hours',
                'value_type' => SettingValueType::Integer,
                'description' => 'Hours past a scheduled visit before an unconfirmed visit is treated as a no-show.',
            ],
            [
                'key' => 'visits.max_concurrent_pending',
                'value_type' => SettingValueType::Integer,
                'description' => 'Cap on PENDING/SCHEDULED visits a single renter may hold at once.',
            ],
            [
                'key' => 'visits.max_schedule_days',
                'value_type' => SettingValueType::Integer,
                'description' => 'Furthest into the future (days) a renter may schedule a visit.',
            ],
            [
                'key' => 'verification.max_attempts',
                'value_type' => SettingValueType::Integer,
                'description' => 'Identity-verification submission attempts allowed before a cooldown applies.',
            ],
            [
                'key' => 'verification.cooldown_hours',
                'value_type' => SettingValueType::Integer,
                'description' => 'Cooldown window (hours) after exhausting verification attempts.',
            ],
            [
                'key' => 'media.min_photos_to_publish',
                'value_type' => SettingValueType::Integer,
                'description' => 'Photos a listing needs before it can be published (video does not count). 0 turns the rule off.',
            ],
        ];

        foreach ($settings as $setting) {
            PlatformSetting::query()->updateOrCreate(
                ['key' => $setting['key']],
                [
                    'value_type' => $setting['value_type'],
                    'description' => $setting['description'],
                ],
            );
        }
    }
}
