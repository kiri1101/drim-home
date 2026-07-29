<?php

declare(strict_types=1);

use App\Http\Requests\Verification\SubmitVerificationRequest;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The reverse of the ID document.
     *
     * A Cameroonian CNI carries different information on each face, so a reviewer
     * looking only at the front cannot check the pair against each other. The
     * review set becomes front, back, and the existing selfie holding the document.
     *
     * Nullable for two reasons: passports are a single page and have no reverse,
     * and any verification submitted before this column existed has no back image
     * to backfill. Which document types actually require it is enforced in
     * {@see SubmitVerificationRequest}, where the
     * rule can follow the document type rather than the storage layer having to.
     */
    public function up(): void
    {
        Schema::table('identity_verifications', function (Blueprint $table): void {
            $table->string('document_back_path')->nullable()->after('document_path');
        });
    }

    public function down(): void
    {
        Schema::table('identity_verifications', function (Blueprint $table): void {
            $table->dropColumn('document_back_path');
        });
    }
};
