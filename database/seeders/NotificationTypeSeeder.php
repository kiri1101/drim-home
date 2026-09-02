<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\NotificationCategory;
use App\Models\NotificationType;
use Illuminate\Database\Seeder;

/**
 * Registers the eight notification types shipped in Phase 10. `key` matches each
 * Notification's databaseType() slug, and `default_channels` seeds to
 * ['database'] — in-app only until an admin enables more.
 *
 * Idempotent, and **split by owner**: identity is corrected on every run while
 * operator configuration is written on create only. See the note in run().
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
            /*
             * Split by owner, the rule from #105: a seeder must not write a
             * column an admin can edit.
             *
             * `name` and `category` are identity and are corrected on every run.
             * `is_active` and `default_channels` are operator configuration — an
             * admin muting a noisy type, or enabling push on one, must not have
             * it reverted by the next `db:seed`, silently and with nothing in the
             * logs. Both are written on create only.
             *
             * `firstOrNew` rather than `updateOrCreate` because the two sets have
             * to be applied conditionally, and because `default_channels` is NOT
             * NULL — it has to be present on the insert.
             *
             * Fresh installs and the test suite are unaffected: no row exists, so
             * the defaults apply.
             */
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
