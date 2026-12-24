<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\NotificationCategory;
use App\Models\NotificationType;
use Illuminate\Database\Seeder;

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
            $record = NotificationType::query()->firstOrNew(['key' => $type['key']]);

            $record->name = $type['name'];
            $record->category = $type['category'];

            if (! $record->exists) {
                $record->default_channels = ['database'];
                $record->is_active = true;
            }

            $record->save();
        }
    }
}
