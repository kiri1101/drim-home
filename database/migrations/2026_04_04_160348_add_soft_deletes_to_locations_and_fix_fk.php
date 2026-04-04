<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->softDeletes();

            $table->dropForeign(['parent_id']);
            $table->foreign('parent_id')
                ->references('id')->on('locations')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->dropSoftDeletes();

            $table->dropForeign(['parent_id']);
            $table->foreign('parent_id')
                ->references('id')->on('locations')
                ->cascadeOnDelete();
        });
    }
};
