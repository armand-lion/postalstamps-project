<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('timestamp_correction_reversion_attempts', function (Blueprint $table) {
            $table->id();

            $table->uuid('uuid')->unique();

            $table->foreignId('timestamp_correction_batch_id')
                ->constrained(
                    table: 'timestamp_correction_batches',
                    indexName: 'timestamp_reversion_attempts_batch_foreign'
                )
                ->restrictOnDelete();

            // Uitvoering
            $table->string('status', 30)->default('pending');
            $table->string('executed_by');

            // Back-up en integriteit
            $table->string('backup_identifier');
            $table->char('backup_sha256', 64);
            $table->char('report_sha256', 64)->nullable();

            // Tijdstippen in UTC
            $table->dateTime('started_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('failed_at')->nullable();

            $table->text('failure_reason')->nullable();

            $table->timestamps();

            // Indexen
            $table->index(
                ['timestamp_correction_batch_id', 'status'],
                'timestamp_reversion_attempts_batch_status_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('timestamp_correction_reversion_attempts');
    }
};
