<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Change FK strategy from cascadeOnDelete to restrictOnDelete
 * on properties and market_activities tables per project conventions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->dropForeign(['owner_id']);
            $table->dropForeign(['location_id']);
            $table->dropForeign(['property_type_id']);

            $table->foreign('owner_id')
                ->references('id')->on('users')
                ->restrictOnDelete();
            $table->foreign('location_id')
                ->references('id')->on('locations')
                ->restrictOnDelete();
            $table->foreign('property_type_id')
                ->references('id')->on('property_types')
                ->restrictOnDelete();
        });

        Schema::table('market_activities', function (Blueprint $table) {
            $table->dropForeign(['property_id']);
            $table->dropForeign(['user_id']);

            $table->foreign('property_id')
                ->references('id')->on('properties')
                ->restrictOnDelete();
            $table->foreign('user_id')
                ->references('id')->on('users')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->dropForeign(['owner_id']);
            $table->dropForeign(['location_id']);
            $table->dropForeign(['property_type_id']);

            $table->foreign('owner_id')
                ->references('id')->on('users')
                ->cascadeOnDelete();
            $table->foreign('location_id')
                ->references('id')->on('locations')
                ->cascadeOnDelete();
            $table->foreign('property_type_id')
                ->references('id')->on('property_types')
                ->cascadeOnDelete();
        });

        Schema::table('market_activities', function (Blueprint $table) {
            $table->dropForeign(['property_id']);
            $table->dropForeign(['user_id']);

            $table->foreign('property_id')
                ->references('id')->on('properties')
                ->cascadeOnDelete();
            $table->foreign('user_id')
                ->references('id')->on('users')
                ->cascadeOnDelete();
        });
    }
};
