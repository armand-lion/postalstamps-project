<?php

namespace App\Models;

use App\Enums\TimestampCorrectionClassification;
use App\Enums\TimestampCorrectionStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property array<string, mixed> $record_key
 * @property array<string, mixed> $evidence
 * @property TimestampCorrectionClassification $classification
 * @property TimestampCorrectionStatus $status
 * @property CarbonImmutable $original_utc
 * @property int $original_unix_timestamp
 * @property CarbonImmutable $proposed_utc
 * @property int $proposed_unix_timestamp
 * @property int $difference_seconds
 * @property int|null $historical_offset_seconds
 * @property CarbonImmutable|null $applied_utc
 * @property int|null $applied_unix_timestamp
 * @property CarbonImmutable|null $reverted_utc
 * @property int|null $reverted_unix_timestamp
 * @property CarbonImmutable|null $approved_at
 * @property CarbonImmutable|null $applied_at
 * @property CarbonImmutable|null $skipped_at
 * @property CarbonImmutable|null $failed_at
 * @property CarbonImmutable|null $reverted_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class TimestampCorrectionLog extends Model
{
    protected $fillable = [
        'timestamp_correction_batch_id',
        'table_name',
        'record_key',
        'column_name',
        'identity_hash',
        'original_utc',
        'original_unix_timestamp',
        'proposed_utc',
        'proposed_unix_timestamp',
        'difference_seconds',
        'source_timezone',
        'historical_local_time',
        'historical_offset_seconds',
        'classification',
        'reason',
        'evidence',
        'proposal_sha256',
        'status',
        'approval_notes',
        'skip_reason',
        'failure_reason',
        'applied_utc',
        'applied_unix_timestamp',
        'reverted_utc',
        'reverted_unix_timestamp',
        'reversion_notes',
        'approved_at',
        'applied_at',
        'skipped_at',
        'failed_at',
        'reverted_at',
    ];

    protected $attributes = [
        'status' => 'pending',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'record_key' => 'array',
            'evidence' => 'array',
            'classification' => TimestampCorrectionClassification::class,
            'status' => TimestampCorrectionStatus::class,
            'original_utc' => 'immutable_datetime',
            'original_unix_timestamp' => 'integer',
            'proposed_utc' => 'immutable_datetime',
            'proposed_unix_timestamp' => 'integer',
            'difference_seconds' => 'integer',
            'historical_offset_seconds' => 'integer',
            'applied_utc' => 'immutable_datetime',
            'applied_unix_timestamp' => 'integer',
            'reverted_utc' => 'immutable_datetime',
            'reverted_unix_timestamp' => 'integer',
            'approved_at' => 'immutable_datetime',
            'applied_at' => 'immutable_datetime',
            'skipped_at' => 'immutable_datetime',
            'failed_at' => 'immutable_datetime',
            'reverted_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<TimestampCorrectionBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(
            TimestampCorrectionBatch::class,
            'timestamp_correction_batch_id'
        );
    }
}
