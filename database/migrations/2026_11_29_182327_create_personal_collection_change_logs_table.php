<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personal_collection_change_logs', function (Blueprint $table) {
            $table->id();

            $table->foreignId('personal_collection_change_batch_id')
                ->constrained('personal_collection_change_batches', indexName: 'pccl_batch_fk')
                ->cascadeOnDelete();

            $table->string('copy_type', 50);
            $table->unsignedBigInteger('copy_id');

            $table->unsignedBigInteger('object_id');
            $table->string('object_name');

            $table->string('entity_type', 50);
            $table->unsignedBigInteger('entity_id');

            $table->string('action', 20);

            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();

            $table->timestamps();

            $table->index(['copy_type', 'copy_id'], 'pccl_copy_index');
            $table->index(['copy_type', 'object_id'], 'pccl_object_index');
            $table->index(['entity_type', 'entity_id'], 'pccl_entity_index');
            $table->index('action', 'pccl_action_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_collection_change_logs');
    }
};
