<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('properties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->foreignId('location_id')
                ->constrained()
                ->cascadeOnDelete();
            $table->foreignId('property_type_id')
                ->constrained('property_types')
                ->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->integer('bedrooms')->nullable()->index();
            $table->integer('bathrooms')->nullable();
            $table->integer('toilets')->nullable();
            $table->decimal('size', 10, 2)->nullable()->comment('in square meters');
            $table->boolean('is_furnished')->default(false);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['owner_id', 'location_id', 'property_type_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('properties');
    }
};
