<?php

namespace App\Models;

use App\Enums\PersonalCollectionChangeAction;
use App\Enums\PersonalCollectionCopyType;
use App\Enums\PersonalCollectionEntityType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property array<string, mixed>|null $old_values
 * @property array<string, mixed>|null $new_values
 */
class PersonalCollectionChangeLog extends Model
{
    protected $fillable = [
        'personal_collection_change_batch_id',
        'copy_type',
        'copy_id',
        'object_id',
        'object_name',
        'entity_type',
        'entity_id',
        'action',
        'old_values',
        'new_values',
    ];

    protected function casts(): array
    {
        return [
            'personal_collection_change_batch_id' => 'integer',
            'copy_type' => PersonalCollectionCopyType::class,
            'copy_id' => 'integer',
            'object_id' => 'integer',
            'entity_type' => PersonalCollectionEntityType::class,
            'entity_id' => 'integer',
            'action' => PersonalCollectionChangeAction::class,
            'old_values' => 'array',
            'new_values' => 'array',
        ];
    }

    /**
     * Geef de bijbehorende wijzigingsbatch terug.
     *
     * @return BelongsTo<PersonalCollectionChangeBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(
            PersonalCollectionChangeBatch::class,
            'personal_collection_change_batch_id'
        );
    }
}
