<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The avatar becomes uploaded media instead of a URL someone else hosts (#135).
 *
 * `profiles.avatar_url` accepted any URL and every profile viewer's browser
 * fetched it: a tracking pixel that logs who looks at which agent, or an image
 * that changes after it was moderated. Replacing it with a reference to a row
 * in `media` puts the avatar on our own disk, through the pipeline that strips
 * EXIF and builds derivatives.
 *
 * `nullOnDelete`, so deleting the media row (an avatar replaced, or a takedown)
 * leaves the profile without an avatar rather than pointing at nothing.
 *
 * Pre-launch, so the old external values are simply dropped with the column —
 * nothing worth migrating, and re-uploading is the only honest way to bring an
 * image onto our disk.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $table): void {
            // The index rides along in the same ALTER as the column it covers,
            // which is why this migration is allowlisted in the CONCURRENTLY
            // sweep: on a table that has no such column yet, there is nothing to
            // lock out of.
            $table->foreignId('avatar_media_id')->nullable()->after('bio')->constrained('media')->nullOnDelete();

            // PostgreSQL does not index a foreign key for you, and the
            // nullOnDelete cascade scans this column every time a media row is
            // deleted — which is every avatar replacement and every takedown.
            $table->index('avatar_media_id');

            $table->dropColumn('avatar_url');
        });
    }

    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('avatar_media_id');
            $table->string('avatar_url')->nullable()->after('bio');
        });
    }
};
