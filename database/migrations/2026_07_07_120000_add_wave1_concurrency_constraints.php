<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Wave 1 of the 2026-07 backend audit remediation — DB-level backstops for the
 * check-then-act idempotency/concurrency guards that previously lived only in
 * PHP. Each index turns a racy "SELECT … if none → INSERT" into an invariant
 * the database enforces, so concurrent duplicate deliveries can no longer stack
 * rows (grants #10/#11, KYC #12, booking #15, media primary #17, conversation
 * #18). PostgreSQL partial indexes let us scope each rule to exactly the rows it
 * governs — soft-deleted rows and role-specific referral columns are excluded.
 *
 * ⚠️ Reworked before the first deploy onto populated data. This originally used
 * plain `CREATE UNIQUE INDEX`, which holds an ACCESS EXCLUSIVE lock on each
 * table for the whole build — blocking every read and write to five tables —
 * and had no pre-check, so one pre-existing duplicate row would abort it partway.
 *
 * Three things make the concurrent version safe rather than merely non-blocking:
 *
 * 1. **Every probe runs before any index is built.** A concurrent unique build
 *    validates existing rows at the end of its second pass, so a violation
 *    surfaces *after* minutes of work — and since this migration cannot run in a
 *    transaction, the indexes built before it are already committed. Failing up
 *    front is the difference between "nothing happened, here is what to fix" and
 *    a half-migrated schema.
 * 2. **An invalid namesake is dropped before each build.** A failed concurrent
 *    build leaves its index in place marked `indisvalid = false`: ignored by the
 *    planner, still maintained on every write, and — the part that bites — still
 *    visible to `IF NOT EXISTS`, so a plain retry succeeds without building
 *    anything.
 * 3. **The probes deliberately delete nothing.** Which duplicate grant to void,
 *    or which of two live visits to cancel, is a business decision with a person
 *    on the other end of it, not something a schema migration should make
 *    silently at 03:00.
 */
return new class extends Migration
{
    /**
     * CREATE INDEX CONCURRENTLY cannot run inside a transaction block, and
     * Laravel wraps PostgreSQL migrations in one by default.
     */
    public $withinTransaction = false;

    /**
     * @var array<string, string> index name => CREATE statement
     */
    private array $indexes = [
        // #10 (QUAL-2) — one grant per (user, campaign) for the campaign-driven
        // mechanisms. Referral grants legitimately repeat (user_id, campaign_id)
        // for an inviter and are covered by the two indexes below; manual grants
        // carry a null campaign_id and are intentionally stackable.
        'user_grants_user_campaign_unique' => "CREATE UNIQUE INDEX CONCURRENTLY IF NOT EXISTS user_grants_user_campaign_unique ON user_grants (user_id, campaign_id)
             WHERE campaign_id IS NOT NULL AND source <> 'referral' AND deleted_at IS NULL",

        // #11 (MED-2) — an invitee may redeem at most one referral code in their
        // lifetime. The invitee's grant is the one carrying inviter_id.
        'user_grants_referral_invitee_unique' => "CREATE UNIQUE INDEX CONCURRENTLY IF NOT EXISTS user_grants_referral_invitee_unique ON user_grants (user_id)
             WHERE source = 'referral' AND inviter_id IS NOT NULL AND deleted_at IS NULL",

        // #11 (MED-2) — each (inviter, invitee) pair earns the inviter exactly one
        // reward. The inviter's grant is the one carrying referred_user_id.
        'user_grants_referral_inviter_pair_unique' => "CREATE UNIQUE INDEX CONCURRENTLY IF NOT EXISTS user_grants_referral_inviter_pair_unique ON user_grants (user_id, referred_user_id)
             WHERE source = 'referral' AND referred_user_id IS NOT NULL AND deleted_at IS NULL",

        // #12 (QUAL-4) — one identity → one verified account. A document number
        // hash may back at most one APPROVED verification.
        'identity_verifications_approved_document_unique' => "CREATE UNIQUE INDEX CONCURRENTLY IF NOT EXISTS identity_verifications_approved_document_unique ON identity_verifications (document_number_hash)
             WHERE status = 'approved' AND deleted_at IS NULL",

        // #15 (QUAL-3) — a renter may hold at most one non-terminal visit per
        // listing (mirrors VisitService::assertBookable's duplicate guard).
        'visits_renter_listing_active_unique' => "CREATE UNIQUE INDEX CONCURRENTLY IF NOT EXISTS visits_renter_listing_active_unique ON visits (renter_id, market_activity_id)
             WHERE status NOT IN ('cancelled', 'completed', 'expired') AND deleted_at IS NULL",

        // #17 (QUAL-7) — at most one primary media item per parent (media has no
        // soft deletes).
        'media_one_primary_per_parent_unique' => 'CREATE UNIQUE INDEX CONCURRENTLY IF NOT EXISTS media_one_primary_per_parent_unique ON media (mediable_type, mediable_id)
             WHERE is_primary = true',

        // #18 (QUAL-16) — one conversation per visit (listing conversations have a
        // null visit_id and remain deduplicated at the service layer).
        'conversations_visit_unique' => 'CREATE UNIQUE INDEX CONCURRENTLY IF NOT EXISTS conversations_visit_unique ON conversations (visit_id)
             WHERE visit_id IS NOT NULL AND deleted_at IS NULL',
    ];

    /**
     * One probe per unique index, each mirroring that index's WHERE clause
     * exactly. A probe broader or narrower than the index it guards is worse
     * than none: it either reports a problem that will not happen, or clears a
     * build that is going to fail.
     *
     * Every grouped column is NOT NULL except `conversations.visit_id`, whose
     * predicate already excludes NULL. That matters — PostgreSQL allows repeated
     * NULLs in a unique index, so grouping a nullable column would report
     * duplicates the index itself would have accepted.
     *
     * @var array<string, array{0: string, 1: string}> index name => [what it enforces, probe]
     */
    private array $duplicateProbes = [
        'user_grants_user_campaign_unique' => [
            'more than one grant for the same user and campaign',
            "SELECT concat_ws('/', user_id, campaign_id) AS offending_key, COUNT(*) AS copies
               FROM user_grants
              WHERE campaign_id IS NOT NULL AND source <> 'referral' AND deleted_at IS NULL
           GROUP BY user_id, campaign_id HAVING COUNT(*) > 1",
        ],
        'user_grants_referral_invitee_unique' => [
            'an invitee who has redeemed more than one referral code',
            "SELECT user_id::text AS offending_key, COUNT(*) AS copies
               FROM user_grants
              WHERE source = 'referral' AND inviter_id IS NOT NULL AND deleted_at IS NULL
           GROUP BY user_id HAVING COUNT(*) > 1",
        ],
        'user_grants_referral_inviter_pair_unique' => [
            'an inviter rewarded more than once for the same invitee',
            "SELECT concat_ws('/', user_id, referred_user_id) AS offending_key, COUNT(*) AS copies
               FROM user_grants
              WHERE source = 'referral' AND referred_user_id IS NOT NULL AND deleted_at IS NULL
           GROUP BY user_id, referred_user_id HAVING COUNT(*) > 1",
        ],
        'identity_verifications_approved_document_unique' => [
            'one identity document approved on more than one account',
            "SELECT document_number_hash AS offending_key, COUNT(*) AS copies
               FROM identity_verifications
              WHERE status = 'approved' AND deleted_at IS NULL
           GROUP BY document_number_hash HAVING COUNT(*) > 1",
        ],
        'visits_renter_listing_active_unique' => [
            'a renter holding more than one live visit on the same listing',
            "SELECT concat_ws('/', renter_id, market_activity_id) AS offending_key, COUNT(*) AS copies
               FROM visits
              WHERE status NOT IN ('cancelled', 'completed', 'expired') AND deleted_at IS NULL
           GROUP BY renter_id, market_activity_id HAVING COUNT(*) > 1",
        ],
        'media_one_primary_per_parent_unique' => [
            'more than one primary image on the same parent record',
            "SELECT concat_ws('/', mediable_type, mediable_id) AS offending_key, COUNT(*) AS copies
               FROM media
              WHERE is_primary = true
           GROUP BY mediable_type, mediable_id HAVING COUNT(*) > 1",
        ],
        'conversations_visit_unique' => [
            'more than one conversation attached to the same visit',
            'SELECT visit_id::text AS offending_key, COUNT(*) AS copies
               FROM conversations
              WHERE visit_id IS NOT NULL AND deleted_at IS NULL
           GROUP BY visit_id HAVING COUNT(*) > 1',
        ],
    ];

    public function up(): void
    {
        $this->guardAgainstExistingDuplicates();

        foreach ($this->indexes as $name => $sql) {
            $this->dropInvalidNamesake($name);
            DB::statement($sql);
        }
    }

    public function down(): void
    {
        foreach (array_keys($this->indexes) as $name) {
            DB::statement("DROP INDEX CONCURRENTLY IF EXISTS {$name}");
        }
    }

    /**
     * Run every probe, and abort before building anything if any of them hits.
     *
     * The message is the point: whoever this wakes needs to know which invariant
     * broke and which rows broke it, not that "a migration failed". Capped at
     * ten keys per invariant so a systemic problem does not print a wall of text.
     */
    private function guardAgainstExistingDuplicates(): void
    {
        $report = [];

        foreach ($this->duplicateProbes as $name => [$description, $probe]) {
            $rows = DB::select($probe);

            if ($rows === []) {
                continue;
            }

            $sample = array_slice(array_map(
                static fn (object $row): string => "{$row->offending_key} (x{$row->copies})",
                $rows,
            ), 0, 10);

            $report[] = sprintf(
                "  %s\n    %d group(s): %s\n    %s%s",
                $name,
                count($rows),
                $description,
                implode(', ', $sample),
                count($rows) > 10 ? ', ...' : '',
            );
        }

        if ($report === []) {
            return;
        }

        throw new RuntimeException(
            "Cannot build the Wave-1 unique indexes: existing rows already violate them.\n\n"
            .implode("\n\n", $report)
            ."\n\nNothing has been changed. Resolve each group first — deciding which row survives\n"
            .'is a business call, so this migration will not guess — then run it again.'
        );
    }

    /**
     * A failed `CREATE INDEX CONCURRENTLY` leaves the index behind marked
     * invalid: never used by the planner, still maintained on every write, and
     * still visible to `IF NOT EXISTS` — so a retry quietly succeeds without
     * building anything. Clearing that corpse is what makes this migration safe
     * to simply run again.
     */
    private function dropInvalidNamesake(string $name): void
    {
        $invalid = DB::selectOne(
            'SELECT 1 FROM pg_class c
               JOIN pg_index i ON i.indexrelid = c.oid
              WHERE c.relname = ? AND i.indisvalid = false',
            [$name],
        );

        if ($invalid !== null) {
            DB::statement("DROP INDEX CONCURRENTLY IF EXISTS {$name}");
        }
    }
};
