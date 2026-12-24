<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public $withinTransaction = false;

    private array $indexes = [
        ['market_activities_user_id_status_index', 'market_activities', 'user_id, status'],

        ['properties_location_id_index', 'properties', 'location_id'],
        ['properties_property_type_id_index', 'properties', 'property_type_id'],

        ['amenity_property_amenity_id_index', 'amenity_property', 'amenity_id'],

        ['visits_market_activity_id_index', 'visits', 'market_activity_id'],
        ['conversations_market_activity_id_index', 'conversations', 'market_activity_id'],
        ['saved_listings_market_activity_id_index', 'saved_listings', 'market_activity_id'],

        ['messages_sender_id_index', 'messages', 'sender_id'],
        ['reviews_reviewer_id_index', 'reviews', 'reviewer_id'],

        ['role_user_role_id_index', 'role_user', 'role_id'],

        ['verification_audit_logs_verification_id_index', 'verification_audit_logs', 'verification_id'],

        ['saved_search_alerts_user_id_index', 'saved_search_alerts', 'user_id'],
        ['saved_search_alerts_search_preference_id_index', 'saved_search_alerts', 'search_preference_id'],

        ['user_notification_preferences_notification_type_id_index', 'user_notification_preferences', 'notification_type_id'],

        ['user_subscriptions_plan_id_index', 'user_subscriptions', 'plan_id'],
        ['user_grants_plan_id_index', 'user_grants', 'plan_id'],
        ['user_grants_inviter_id_index', 'user_grants', 'inviter_id'],
        ['user_grants_referred_user_id_index', 'user_grants', 'referred_user_id'],
    ];

    public function up(): void
    {
        foreach ($this->indexes as [$name, $table, $columns]) {
            DB::statement("CREATE INDEX CONCURRENTLY IF NOT EXISTS {$name} ON {$table} ({$columns})");
        }
    }

    public function down(): void
    {
        foreach ($this->indexes as [$name]) {
            DB::statement("DROP INDEX CONCURRENTLY IF EXISTS {$name}");
        }
    }
};
