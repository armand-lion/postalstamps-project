<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('timestamp_correction_logs', function (Blueprint $table) {
            $table->id();

            $table->foreignId('timestamp_correction_batch_id')
                ->constrained('timestamp_correction_batches')
                ->restrictOnDelete();

            // Identiteit van het oorspronkelijke record
            $table->string('table_name', 64);
            $table->json('record_key');
            $table->string('column_name', 64);
            $table->char('identity_hash', 64);

            // Oorspronkelijke en voorgestelde waarden
            $table->dateTime('original_utc');
            $table->bigInteger('original_unix_timestamp');
            $table->dateTime('proposed_utc');
            $table->bigInteger('proposed_unix_timestamp');
            $table->bigInteger('difference_seconds');

            // Historische tijdzonegegevens
            $table->string('source_timezone', 100)->nullable();
            $table->dateTime('historical_local_time')->nullable();
            $table->integer('historical_offset_seconds')->nullable();

            // Classificatie, bewijs en integriteit
            $table->string('classification', 30);
            $table->text('reason');
            $table->json('evidence');
            $table->char('proposal_sha256', 64);

            // Status en toelichtingen
            $table->string('status', 30)->default('pending');
            $table->text('approval_notes')->nullable();
            $table->text('skip_reason')->nullable();
            $table->text('failure_reason')->nullable();

            // Werkelijk toegepaste waarden
            $table->dateTime('applied_utc')->nullable();
            $table->bigInteger('applied_unix_timestamp')->nullable();

            // Werkelijk herstelde waarden
            $table->dateTime('reverted_utc')->nullable();
            $table->bigInteger('reverted_unix_timestamp')->nullable();
            $table->text('reversion_notes')->nullable();

            // Tijdstippen in UTC
            $table->dateTime('approved_at')->nullable();
            $table->dateTime('applied_at')->nullable();
            $table->dateTime('skipped_at')->nullable();
            $table->dateTime('failed_at')->nullable();
            $table->dateTime('reverted_at')->nullable();

            $table->timestamps();

            // Indexen
            $table->unique(
                ['timestamp_correction_batch_id', 'identity_hash'],
                'timestamp_correction_logs_batch_identity_unique'
            );

            $table->index(['identity_hash', 'status']);
            $table->index(
                ['timestamp_correction_batch_id', 'status'],
                'timestamp_correction_logs_batch_status_index'
            );
            $table->index(['table_name', 'column_name']);
            $table->index('proposal_sha256');
            $table->index('classification');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('timestamp_correction_logs');
    }
};
