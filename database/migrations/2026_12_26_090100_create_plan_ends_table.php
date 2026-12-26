<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_ends', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16);
            $table->string('name');
            $table->date('comes_down_on');
            $table->unsignedSmallInteger('reminded_days')->nullable();
            $table->unsignedInteger('kept_count')->nullable();
            $table->unsignedInteger('drafted_count')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'comes_down_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_ends');
    }
};
