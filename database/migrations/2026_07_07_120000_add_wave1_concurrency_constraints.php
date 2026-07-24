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
 */
return new class extends Migration
{
    /**
     * @var array<string, string> index name => CREATE statement
     */
    private array $indexes = [
        // #10 (QUAL-2) — one grant per (user, campaign) for the campaign-driven
        // mechanisms. Referral grants legitimately repeat (user_id, campaign_id)
        // for an inviter and are covered by the two indexes below; manual grants
        // carry a null campaign_id and are intentionally stackable.
        'user_grants_user_campaign_unique' => "CREATE UNIQUE INDEX user_grants_user_campaign_unique ON user_grants (user_id, campaign_id)
             WHERE campaign_id IS NOT NULL AND source <> 'referral' AND deleted_at IS NULL",

        // #11 (MED-2) — an invitee may redeem at most one referral code in their
        // lifetime. The invitee's grant is the one carrying inviter_id.
        'user_grants_referral_invitee_unique' => "CREATE UNIQUE INDEX user_grants_referral_invitee_unique ON user_grants (user_id)
             WHERE source = 'referral' AND inviter_id IS NOT NULL AND deleted_at IS NULL",

        // #11 (MED-2) — each (inviter, invitee) pair earns the inviter exactly one
        // reward. The inviter's grant is the one carrying referred_user_id.
        'user_grants_referral_inviter_pair_unique' => "CREATE UNIQUE INDEX user_grants_referral_inviter_pair_unique ON user_grants (user_id, referred_user_id)
             WHERE source = 'referral' AND referred_user_id IS NOT NULL AND deleted_at IS NULL",

        // #12 (QUAL-4) — one identity → one verified account. A document number
        // hash may back at most one APPROVED verification.
        'identity_verifications_approved_document_unique' => "CREATE UNIQUE INDEX identity_verifications_approved_document_unique ON identity_verifications (document_number_hash)
             WHERE status = 'approved' AND deleted_at IS NULL",

        // #15 (QUAL-3) — a renter may hold at most one non-terminal visit per
        // listing (mirrors VisitService::assertBookable's duplicate guard).
        'visits_renter_listing_active_unique' => "CREATE UNIQUE INDEX visits_renter_listing_active_unique ON visits (renter_id, market_activity_id)
             WHERE status NOT IN ('cancelled', 'completed', 'expired') AND deleted_at IS NULL",

        // #17 (QUAL-7) — at most one primary media item per parent (media has no
        // soft deletes).
        'media_one_primary_per_parent_unique' => 'CREATE UNIQUE INDEX media_one_primary_per_parent_unique ON media (mediable_type, mediable_id)
             WHERE is_primary = true',

        // #18 (QUAL-16) — one conversation per visit (listing conversations have a
        // null visit_id and remain deduplicated at the service layer).
        'conversations_visit_unique' => 'CREATE UNIQUE INDEX conversations_visit_unique ON conversations (visit_id)
             WHERE visit_id IS NOT NULL AND deleted_at IS NULL',
    ];

    public function up(): void
    {
        foreach ($this->indexes as $sql) {
            DB::statement($sql);
        }
    }

    public function down(): void
    {
        foreach (array_keys($this->indexes) as $name) {
            DB::statement("DROP INDEX IF EXISTS {$name}");
        }
    }
};
