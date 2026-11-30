<?php

namespace App\Models;

use App\Enums\PersonalCollectionOperation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PersonalCollectionChangeBatch extends Model
{
    protected $fillable = [
        'user_id',
        'operation',
        'description',
        'copy_count',
        'operations',
    ];

    protected function casts(): array
    {
        return [
            'operation' => PersonalCollectionOperation::class,
            'copy_count' => 'integer',
            'operations' => 'array',
        ];
    }

    /**
     * Geef de eigenaar van de wijzigingsbatch terug.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Geef de afzonderlijke wijzigingen binnen deze batch terug.
     *
     * @return HasMany<PersonalCollectionChangeLog, $this>
     */
    public function logs(): HasMany
    {
        return $this->hasMany(PersonalCollectionChangeLog::class);
    }
}
