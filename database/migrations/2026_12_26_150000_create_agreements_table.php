<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agreements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('document', 16);
            $table->string('version', 40);
            $table->string('action', 16);
            $table->timestamp('created_at');
            $table->index(['user_id', 'document', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agreements');
    }
};
