<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('timestamp_correction_batches', function (Blueprint $table) {
            $table->id();

            $table->uuid('uuid')->unique();

            // Database- en omgevingsgegevens
            $table->string('connection_name', 100);
            $table->string('database_name');
            $table->string('database_version');
            $table->string('application_timezone', 100);
            $table->string('source_timezone', 100)->nullable();
            $table->string('database_session_timezone', 100);
            $table->string('git_commit', 64)->nullable();

            // Rapportage en integriteit
            $table->uuid('report_identifier');
            $table->char('report_sha256', 64);
            $table->string('backup_identifier')->nullable();
            $table->char('backup_sha256', 64)->nullable();
            $table->char('approval_sha256', 64)->nullable();
            $table->char('cancellation_sha256', 64)->nullable();
            $table->char('reversion_sha256', 64)->nullable();
            $table->unsignedSmallInteger('schema_version');

            // Status en aantallen
            $table->string('status', 30)->default('pending');
            $table->unsignedBigInteger('inventory_count')->default(0);
            $table->unsignedBigInteger('selected_count')->default(0);
            $table->unsignedBigInteger('approved_count')->default(0);
            $table->unsignedBigInteger('applied_count')->default(0);
            $table->unsignedBigInteger('skipped_count')->default(0);
            $table->unsignedBigInteger('reverted_count')->default(0);

            // Verantwoordelijke personen
            $table->string('created_by');
            $table->string('approved_by')->nullable();
            $table->string('executed_by')->nullable();
            $table->string('reverted_by')->nullable();
            $table->string('cancelled_by')->nullable();

            // Toelichtingen
            $table->text('approval_notes')->nullable();
            $table->text('execution_notes')->nullable();
            $table->text('reversion_notes')->nullable();
            $table->text('failure_reason')->nullable();
            $table->text('cancellation_reason')->nullable();

            // Tijdstippen in UTC
            $table->dateTime('inventory_at');
            $table->dateTime('approved_at')->nullable();
            $table->dateTime('execution_started_at')->nullable();
            $table->dateTime('execution_completed_at')->nullable();
            $table->dateTime('failed_at')->nullable();
            $table->dateTime('reverted_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();

            $table->timestamps();

            // Indexen
            $table->index('report_identifier');
            $table->index('report_sha256');
            $table->index(['status', 'created_at']);
            $table->index(['connection_name', 'database_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('timestamp_correction_batches');
    }
};
