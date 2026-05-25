<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\NotificationCategory;
use App\Models\NotificationType;
use Illuminate\Database\Seeder;

/**
 * Registers the eight notification types shipped in Phase 10. `key` matches each
 * Notification's databaseType() slug. In-app only at launch, so default_channels
 * is ['database'] across the board. Idempotent (updateOrCreate on key).
 */
class NotificationTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            ['key' => 'subscription_expiring', 'name' => 'Subscription expiring', 'category' => NotificationCategory::Important],
            ['key' => 'dispute_resolved', 'name' => 'Dispute resolved', 'category' => NotificationCategory::Important],
            ['key' => 'report_resolved', 'name' => 'Report resolved', 'category' => NotificationCategory::Important],
            ['key' => 'visit_no_show', 'name' => 'Visit no-show', 'category' => NotificationCategory::Important],
            ['key' => 'identity_verified', 'name' => 'Identity verified', 'category' => NotificationCategory::Informational],
            ['key' => 'profile_completed', 'name' => 'Profile completed', 'category' => NotificationCategory::Informational],
            ['key' => 'review_milestone', 'name' => 'Review milestone', 'category' => NotificationCategory::Informational],
            ['key' => 'login_from_new_device', 'name' => 'New device login', 'category' => NotificationCategory::Critical],
        ];

        foreach ($types as $type) {
            NotificationType::query()->updateOrCreate(
                ['key' => $type['key']],
                [
                    'name' => $type['name'],
                    'category' => $type['category'],
                    'default_channels' => ['database'],
                    'is_active' => true,
                ],
            );
        }
    }
}
