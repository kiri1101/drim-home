<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\SettingValueType;
use App\Models\PlatformSetting;
use Illuminate\Database\Seeder;

/**
 * Registers the operational knobs that are admin-tunable at runtime (Phase
 * 12.6; `media.min_photos_to_publish` added in #131). Each row is seeded with `value = null`, meaning "no override — use the
 * config default"; an admin PATCH sets the override, and clearing it back to
 * null reverts to config. `key` mirrors the config dot-path so the
 * platform_setting() helper's fallback is a plain config($key) read.
 *
 * Deliberately excluded: trust weights (interdependent + need a recompute to
 * apply) and verification secrets/disk (security/infra). Those stay in config.
 * Idempotent (updateOrCreate on key) and never clobbers an existing override.
 */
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
