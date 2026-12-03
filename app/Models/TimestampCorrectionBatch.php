<?php

namespace App\Models;

use App\Enums\TimestampCorrectionBatchStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TimestampCorrectionBatch extends Model
{
    protected $fillable = [
        'uuid',
        'connection_name',
        'database_name',
        'database_version',
        'application_timezone',
        'source_timezone',
        'database_session_timezone',
        'git_commit',
        'report_identifier',
        'report_sha256',
        'backup_identifier',
        'backup_sha256',
        'approval_sha256',
        'cancellation_sha256',
        'reversion_sha256',
        'schema_version',
        'status',
        'inventory_count',
        'selected_count',
        'approved_count',
        'applied_count',
        'skipped_count',
        'reverted_count',
        'created_by',
        'approved_by',
        'executed_by',
        'reverted_by',
        'cancelled_by',
        'approval_notes',
        'execution_notes',
        'reversion_notes',
        'failure_reason',
        'cancellation_reason',
        'inventory_at',
        'approved_at',
        'execution_started_at',
        'execution_completed_at',
        'failed_at',
        'reverted_at',
        'cancelled_at',
    ];

    protected $attributes = [
        'status' => 'pending',
        'inventory_count' => 0,
        'selected_count' => 0,
        'approved_count' => 0,
        'applied_count' => 0,
        'skipped_count' => 0,
        'reverted_count' => 0,
    ];

    protected function casts(): array
    {
        return [
            'status' => TimestampCorrectionBatchStatus::class,
            'schema_version' => 'integer',
            'inventory_count' => 'integer',
            'selected_count' => 'integer',
            'approved_count' => 'integer',
            'applied_count' => 'integer',
            'skipped_count' => 'integer',
            'reverted_count' => 'integer',
            'inventory_at' => 'immutable_datetime',
            'approved_at' => 'immutable_datetime',
            'execution_started_at' => 'immutable_datetime',
            'execution_completed_at' => 'immutable_datetime',
            'failed_at' => 'immutable_datetime',
            'reverted_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<TimestampCorrectionLog, $this>
     */
    public function logs(): HasMany
    {
        return $this->hasMany(TimestampCorrectionLog::class);
    }

    /**
     * @return HasMany<TimestampCorrectionReversionAttempt, $this>
     */
    public function reversionAttempts(): HasMany
    {
        return $this->hasMany(TimestampCorrectionReversionAttempt::class);
    }
}
