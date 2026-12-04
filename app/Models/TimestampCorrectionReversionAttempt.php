<?php

namespace App\Models;

use App\Enums\TimestampCorrectionReversionAttemptStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property TimestampCorrectionReversionAttemptStatus $status
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $failed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class TimestampCorrectionReversionAttempt extends Model
{
    protected $fillable = [
        'uuid',
        'timestamp_correction_batch_id',
        'status',
        'executed_by',
        'backup_identifier',
        'backup_sha256',
        'report_sha256',
        'started_at',
        'completed_at',
        'failed_at',
        'failure_reason',
    ];

    protected $attributes = [
        'status' => TimestampCorrectionReversionAttemptStatus::Pending->value,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TimestampCorrectionReversionAttemptStatus::class,
            'started_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'failed_at' => 'immutable_datetime',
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
