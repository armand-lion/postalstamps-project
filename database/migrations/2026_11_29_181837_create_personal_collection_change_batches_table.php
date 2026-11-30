<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personal_collection_change_batches', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->string('operation', 50);
            $table->text('description')->nullable();
            $table->unsignedInteger('copy_count')->default(0);
            $table->json('operations')->nullable();

            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['user_id', 'operation']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_collection_change_batches');
    }
};
