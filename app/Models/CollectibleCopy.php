<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CollectibleCopy extends Model
{
    protected $fillable = [
        'user_id',
        'collectible_id',
        'condition_id',
        'quantity',
        'acquisition_date',
        'purchase_price',
        'purchase_currency',
        'acquisition_method',
        'is_variant',
        'variant_description',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'collectible_id' => 'integer',
            'condition_id' => 'integer',
            'quantity' => 'integer',
            'acquisition_date' => 'date',
            'purchase_price' => 'decimal:2',
            'is_variant' => 'boolean',
        ];
    }

    /**
     * Het bijzondere verzamelobject waarvan dit
     * een persoonlijk exemplaar is.
     *
     * @return BelongsTo<Collectible, $this>
     */
    public function collectible(): BelongsTo
    {
        return $this->belongsTo(Collectible::class);
    }

    /**
     * De conditie van dit persoonlijke exemplaar.
     *
     * @return BelongsTo<Condition, $this>
     */
    public function condition(): BelongsTo
    {
        return $this->belongsTo(Condition::class);
    }

    /**
     * De gebruiker die eigenaar is van dit persoonlijke exemplaar.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<CollectibleCopyImage, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(CollectibleCopyImage::class);
    }

    /**
     * De vertalingen van de beschrijving van
     * bijzondere varianten en afwijkingen.
     *
     * @return HasMany<CollectibleCopyTranslation, $this>
     */
    public function translations(): HasMany
    {
        return $this->hasMany(CollectibleCopyTranslation::class);
    }
}
