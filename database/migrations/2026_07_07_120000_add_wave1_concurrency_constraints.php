<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public $withinTransaction = false;

    private array $indexes = [
        'user_grants_user_campaign_unique' => "CREATE UNIQUE INDEX CONCURRENTLY IF NOT EXISTS user_grants_user_campaign_unique ON user_grants (user_id, campaign_id)
             WHERE campaign_id IS NOT NULL AND source <> 'referral' AND deleted_at IS NULL",

        'user_grants_referral_invitee_unique' => "CREATE UNIQUE INDEX CONCURRENTLY IF NOT EXISTS user_grants_referral_invitee_unique ON user_grants (user_id)
             WHERE source = 'referral' AND inviter_id IS NOT NULL AND deleted_at IS NULL",

        'user_grants_referral_inviter_pair_unique' => "CREATE UNIQUE INDEX CONCURRENTLY IF NOT EXISTS user_grants_referral_inviter_pair_unique ON user_grants (user_id, referred_user_id)
             WHERE source = 'referral' AND referred_user_id IS NOT NULL AND deleted_at IS NULL",

        'identity_verifications_approved_document_unique' => "CREATE UNIQUE INDEX CONCURRENTLY IF NOT EXISTS identity_verifications_approved_document_unique ON identity_verifications (document_number_hash)
             WHERE status = 'approved' AND deleted_at IS NULL",

        'visits_renter_listing_active_unique' => "CREATE UNIQUE INDEX CONCURRENTLY IF NOT EXISTS visits_renter_listing_active_unique ON visits (renter_id, market_activity_id)
             WHERE status NOT IN ('cancelled', 'completed', 'expired') AND deleted_at IS NULL",

        'media_one_primary_per_parent_unique' => 'CREATE UNIQUE INDEX CONCURRENTLY IF NOT EXISTS media_one_primary_per_parent_unique ON media (mediable_type, mediable_id)
             WHERE is_primary = true',

        'conversations_visit_unique' => 'CREATE UNIQUE INDEX CONCURRENTLY IF NOT EXISTS conversations_visit_unique ON conversations (visit_id)
             WHERE visit_id IS NOT NULL AND deleted_at IS NULL',
    ];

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
