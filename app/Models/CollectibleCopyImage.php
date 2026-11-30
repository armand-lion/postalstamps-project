<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CollectibleCopyImage extends Model
{
    protected $fillable = [
        'collectible_copy_id',
        'path',
        'image_type',
        'alt_text',
        'is_primary',
    ];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<CollectibleCopy, $this>
     */
    public function collectibleCopy(): BelongsTo
    {
        return $this->belongsTo(CollectibleCopy::class);
    }
}
