<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_grants', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained('promotional_campaigns')->nullOnDelete();
            $table->string('source', 16);
            $table->timestamp('granted_at');
            $table->timestamp('expires_at');
            $table->string('reason')->nullable();
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();

            // Referral mechanism uses two roles. For the invitee's grant, `inviter_id` points
            // to whose code was used. For the inviter's reward grant, `referred_user_id` points
            // to the newly-signed-up user that earned them the reward. Both columns are null
            // for non-referral grants.
            $table->foreignId('inviter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('referred_user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'expires_at']);
            $table->index(['campaign_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_grants');
    }
};
