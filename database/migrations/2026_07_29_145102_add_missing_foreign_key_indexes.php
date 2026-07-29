<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Indexes for foreign keys that need them (issue #90).
 *
 * On PostgreSQL a foreign key creates a constraint and nothing else — unlike
 * MySQL/InnoDB, where the engine indexes FK columns automatically. This schema
 * was built on that assumption throughout, and it had already produced three
 * findings one at a time (audit #30, #31, and #89) before a catalog sweep showed
 * **38 of 70 foreign keys had no index leading with the FK column**. A btree is
 * only searchable from its leading column, so an index that merely *contains* the
 * column does not count.
 *
 * Two independent reasons an FK needs an index, and the second is easy to miss:
 *
 * 1. It appears in a query predicate, or backs a relation that gets loaded.
 * 2. PostgreSQL scans the child table whenever a *parent* row is deleted or its
 *    key updated. This project defaults to `restrictOnDelete()`, so that check
 *    runs on every parent delete — even for columns the application never
 *    filters on.
 *
 * **Not all 38 are indexed here, deliberately.** Each index costs write
 * throughput on every insert and update of its table, plus storage and vacuum
 * work. The 20 skipped are listed in `tests/Feature/Schema/ForeignKeyIndexTest.php`
 * with a reason each, and that test fails if a new unindexed FK appears — so the
 * next one cannot land silently, and skipping one requires writing down why.
 *
 * Built CONCURRENTLY, outside a transaction. Harmless on today's empty database,
 * but it means none of these join the pre-launch rework list that the three
 * earlier index migrations are on. **Standing rule: every new index migration is
 * written this way.**
 */
return new class extends Migration
{
    /**
     * CREATE INDEX CONCURRENTLY cannot run inside a transaction block, and Laravel
     * wraps PostgreSQL migrations in one by default.
     */
    public $withinTransaction = false;

    /**
     * Indexed because the column is queried, or backs a pivot lookup that
     * `whereHas` drives. Each entry: [index name, table, column list].
     *
     * @var list<array{0: string, 1: string, 2: string}>
     */
    private array $indexes = [
        // Agent dashboard (GET /my-listings) and the slice-4 publishing take-down
        // both filter user_id; the trailing status narrows to ACTIVE. Issue #89.
        ['market_activities_user_id_status_index', 'market_activities', 'user_id, status'],

        // Listing search filters both through whereHas('property', …).
        ['properties_location_id_index', 'properties', 'location_id'],
        ['properties_property_type_id_index', 'properties', 'property_type_id'],

        // Amenity filtering on listing search joins the pivot from the amenity side.
        ['amenity_property_amenity_id_index', 'amenity_property', 'amenity_id'],

        // Listing-scoped lookups. Each of these tables grows without bound.
        ['visits_market_activity_id_index', 'visits', 'market_activity_id'],
        ['conversations_market_activity_id_index', 'conversations', 'market_activity_id'],
        ['saved_listings_market_activity_id_index', 'saved_listings', 'market_activity_id'],

        // Chat and reviews, read by author.
        ['messages_sender_id_index', 'messages', 'sender_id'],
        ['reviews_reviewer_id_index', 'reviews', 'reviewer_id'],

        // whereHas('roles', name = …) — used by the admin user filter and the
        // last-administrator guard. The pivot grows with the user table, so
        // resolving a role to its members was a scan of every role assignment.
        ['role_user_role_id_index', 'role_user', 'role_id'],

        // Append-only audit trail read per verification.
        ['verification_audit_logs_verification_id_index', 'verification_audit_logs', 'verification_id'],

        // Saved-search alerts, read from both sides.
        ['saved_search_alerts_user_id_index', 'saved_search_alerts', 'user_id'],
        ['saved_search_alerts_search_preference_id_index', 'saved_search_alerts', 'search_preference_id'],

        // Admin notification-type config touches every user's preference row.
        ['user_notification_preferences_notification_type_id_index', 'user_notification_preferences', 'notification_type_id'],

        // Plan-scoped reporting and the referral grant lookups.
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
