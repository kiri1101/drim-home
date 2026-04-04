<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /** @var array<int, string> */
    private array $tables = [
        'users',
        'profiles',
        'roles',
        'wallets',
        'properties',
        'property_types',
        'locations',
        'media',
        'amenities',
        'amenity_categories',
        'market_activities',
        'renter_situations',
        'search_preferences',
        'saved_listings',
        'saved_search_alerts',
    ];

    public function up(): void
    {
        foreach ($this->tables as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->uuid('uuid')->nullable()->after('id');
            });

            // Generate UUIDs for existing rows
            DB::table($table)->whereNull('uuid')->eachById(function ($row) use ($table) {
                DB::table($table)->where('id', $row->id)->update(['uuid' => Str::uuid()->toString()]);
            });

            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->uuid('uuid')->nullable(false)->unique()->change();
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropColumn('uuid');
            });
        }
    }
};
