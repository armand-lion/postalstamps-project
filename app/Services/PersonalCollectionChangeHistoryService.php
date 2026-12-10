<?php

namespace App\Services;

use App\Enums\PersonalCollectionChangeAction;
use App\Enums\PersonalCollectionCopyType;
use App\Enums\PersonalCollectionEntityType;
use App\Enums\PersonalCollectionOperation;
use App\Models\CollectibleCopy;
use App\Models\CollectibleCopyImage;
use App\Models\CollectibleCopyTranslation;
use App\Models\PersonalCollectionChangeBatch;
use App\Models\PersonalCollectionChangeLog;
use App\Models\StampCopy;
use App\Models\StampCopyImage;
use App\Models\StampCopyTranslation;
use App\Models\StampCopyValuation;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;

class PersonalCollectionChangeHistoryService
{
    private const STAMP_COPY_FIELDS = [
        'stamp_id',
        'condition_id',
        'quantity',
        'acquisition_date',
        'purchase_price',
        'purchase_currency',
        'acquisition_method',
        'watermark',
        'perforation',
        'gum_condition',
        'is_variant',
        'variant_description',
        'notes',
    ];

    private const COLLECTIBLE_COPY_FIELDS = [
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

    private const IMAGE_FIELDS = [
        'path',
        'image_type',
        'alt_text',
        'is_primary',
    ];

    private const VALUATION_FIELDS = [
        'valuation_date',
        'value',
        'currency',
        'source',
        'notes',
    ];

    private const TRANSLATION_FIELDS = [
        'locale',
        'variant_description',
    ];

    /**
     * Controleer of er een actieve databasetransactie bestaat.
     */
    private function ensureActiveTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException(
                __('Persoonlijke wijzigingsgeschiedenis moet binnen een databasetransactie worden geregistreerd.')
            );
        }
    }

    /**
     * Maak een persoonlijke wijzigingsbatch aan.
     *
     * @param  array<string, mixed>|null  $operations
     */
    public function createBatch(
        User $user,
        PersonalCollectionOperation $operation,
        ?string $description = null,
        ?array $operations = null
    ): PersonalCollectionChangeBatch {
        $this->ensureActiveTransaction();

        $batch = $user->personalCollectionChangeBatches()->create([
            'operation' => $operation,
            'description' => $description,
            'copy_count' => 0,
            'operations' => $operations,
        ]);

        if (! $batch->exists) {
            throw new RuntimeException(
                __('De persoonlijke wijzigingsbatch kon niet worden aangemaakt.')
            );
        }

        return $batch;
    }

    /**
     * Controleer of het persoonlijke exemplaar bij de eigenaar
     * van de wijzigingsbatch hoort.
     */
    private function ensureCopyOwnership(
        PersonalCollectionChangeBatch $batch,
        StampCopy|CollectibleCopy $copy
    ): void {
        if (! $batch->exists || ! $copy->exists) {
            throw new LogicException(
                __('De wijzigingsbatch en het persoonlijke exemplaar moeten bestaan.')
            );
        }

        if ((int) $batch->user_id !== (int) $copy->user_id) {
            throw new LogicException(
                __('Het persoonlijke exemplaar behoort niet toe aan de eigenaar van de wijzigingsbatch.')
            );
        }
    }

    /**
     * Controleer of de entiteit bij het persoonlijke exemplaar hoort.
     */
    private function ensureEntityOwnership(
        StampCopy|CollectibleCopy $copy,
        Model $entity
    ): void {
        $belongsToCopy = match (true) {
            $entity instanceof StampCopy,
            $entity instanceof CollectibleCopy => $entity->is($copy),

            $entity instanceof StampCopyImage,
            $entity instanceof StampCopyValuation,
            $entity instanceof StampCopyTranslation => $copy instanceof StampCopy
                && (int) $entity->stamp_copy_id === (int) $copy->id,

            $entity instanceof CollectibleCopyImage,
            $entity instanceof CollectibleCopyTranslation => $copy instanceof CollectibleCopy
                && (int) $entity->collectible_copy_id === (int) $copy->id,

            default => false,
        };

        if (! $entity->exists || ! $belongsToCopy) {
            throw new LogicException(
                __('De entiteit behoort niet toe aan het opgegeven persoonlijke exemplaar.')
            );
        }
    }

    /**
     * Bepaal het type van het persoonlijke exemplaar.
     */
    private function resolveCopyType(
        StampCopy|CollectibleCopy $copy
    ): PersonalCollectionCopyType {
        return match (true) {
            $copy instanceof StampCopy => PersonalCollectionCopyType::StampCopy,

            $copy instanceof CollectibleCopy => PersonalCollectionCopyType::CollectibleCopy,
        };
    }

    /**
     * Bepaal het type van de gewijzigde entiteit.
     */
    private function resolveEntityType(
        Model $entity
    ): PersonalCollectionEntityType {
        return match (true) {
            $entity instanceof StampCopy,
            $entity instanceof CollectibleCopy => PersonalCollectionEntityType::Copy,

            $entity instanceof StampCopyImage,
            $entity instanceof CollectibleCopyImage => PersonalCollectionEntityType::Image,

            $entity instanceof StampCopyValuation => PersonalCollectionEntityType::Valuation,

            $entity instanceof StampCopyTranslation,
            $entity instanceof CollectibleCopyTranslation => PersonalCollectionEntityType::Translation,

            default => throw new LogicException(
                __('Onbekend entiteit-type voor persoonlijke wijzigingsgeschiedenis.')
            ),
        };
    }

    /**
     * Bepaal welke velden van de entiteit geregistreerd mogen worden.
     *
     * @return array<int, string>
     */
    private function resolveHistoryFields(Model $entity): array
    {
        return match (true) {
            $entity instanceof StampCopy => self::STAMP_COPY_FIELDS,

            $entity instanceof CollectibleCopy => self::COLLECTIBLE_COPY_FIELDS,

            $entity instanceof StampCopyImage,
            $entity instanceof CollectibleCopyImage => self::IMAGE_FIELDS,

            $entity instanceof StampCopyValuation => self::VALUATION_FIELDS,

            $entity instanceof StampCopyTranslation,
            $entity instanceof CollectibleCopyTranslation => self::TRANSLATION_FIELDS,

            default => throw new LogicException(
                __('Geen geschiedenisvelden beschikbaar voor dit entiteit-type.')
            ),
        };
    }

    /**
     * Normaliseer een waarde voor de wijzigingsgeschiedenis.
     */
    private function normalizeValue(string $field, mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return match ($field) {
            'stamp_id',
            'collectible_id',
            'condition_id',
            'quantity' => (int) $value,

            'is_variant',
            'is_primary' => (bool) $value,

            'purchase_price',
            'value' => (string) $value,

            default => $value,
        };
    }

    /**
     * Maak een genormaliseerde momentopname van de entiteit.
     *
     * @return array<string, mixed>
     */
    public function snapshot(Model $entity): array
    {
        $values = [];

        foreach ($this->resolveHistoryFields($entity) as $field) {
            $values[$field] = $this->normalizeValue(
                $field,
                $entity->getAttribute($field)
            );
        }

        return $values;
    }

    /**
     * Bepaal welke waarden daadwerkelijk zijn gewijzigd.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array{old_values: array<string, mixed>, new_values: array<string, mixed>}
     */
    private function resolveChanges(
        Model $entity,
        array $before,
        array $after
    ): array {
        $oldValues = [];
        $newValues = [];

        foreach ($this->resolveHistoryFields($entity) as $field) {
            if (
                ! array_key_exists($field, $before)
                || ! array_key_exists($field, $after)
            ) {
                throw new LogicException(
                    __('De momentopname bevat niet alle vereiste geschiedenisvelden.')
                );
            }

            if ($before[$field] === $after[$field]) {
                continue;
            }

            $oldValues[$field] = $before[$field];
            $newValues[$field] = $after[$field];
        }

        return [
            'old_values' => $oldValues,
            'new_values' => $newValues,
        ];
    }

    /**
     * Bepaal de identificatie van het algemene verzamelobject.
     *
     * @return array{object_id: int, object_name: string}
     */
    private function resolveObjectIdentity(
        StampCopy|CollectibleCopy $copy
    ): array {
        $object = match (true) {
            $copy instanceof StampCopy => $copy->stamp()->firstOrFail(),

            $copy instanceof CollectibleCopy => $copy->collectible()->firstOrFail(),
        };

        return [
            'object_id' => (int) $object->id,
            'object_name' => $object->name,
        ];
    }

    /**
     * Registreer een afzonderlijke persoonlijke wijziging.
     *
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    private function recordChange(
        PersonalCollectionChangeBatch $batch,
        StampCopy|CollectibleCopy $copy,
        Model $entity,
        PersonalCollectionChangeAction $action,
        ?array $oldValues,
        ?array $newValues
    ): PersonalCollectionChangeLog {
        $this->ensureActiveTransaction();
        $this->ensureCopyOwnership($batch, $copy);
        $this->ensureEntityOwnership($copy, $entity);

        $objectIdentity = $this->resolveObjectIdentity($copy);

        $log = $batch->logs()->create([
            'copy_type' => $this->resolveCopyType($copy),
            'copy_id' => $copy->id,
            'object_id' => $objectIdentity['object_id'],
            'object_name' => $objectIdentity['object_name'],
            'entity_type' => $this->resolveEntityType($entity),
            'entity_id' => $entity->getKey(),
            'action' => $action,
            'old_values' => $oldValues,
            'new_values' => $newValues,
        ]);

        if (! $log->exists) {
            throw new RuntimeException(
                __('De persoonlijke wijziging kon niet worden geregistreerd.')
            );
        }

        return $log;
    }

    /**
     * Registreer het aanmaken van een persoonlijke entiteit.
     */
    public function recordCreation(
        PersonalCollectionChangeBatch $batch,
        StampCopy|CollectibleCopy $copy,
        Model $entity
    ): PersonalCollectionChangeLog {
        return $this->recordChange(
            $batch,
            $copy,
            $entity,
            PersonalCollectionChangeAction::Created,
            null,
            $this->snapshot($entity)
        );
    }

    /**
     * Registreer het wijzigen van een persoonlijke entiteit.
     *
     * @param  array<string, mixed>  $before
     */
    public function recordUpdate(
        PersonalCollectionChangeBatch $batch,
        StampCopy|CollectibleCopy $copy,
        Model $entity,
        array $before
    ): ?PersonalCollectionChangeLog {
        $this->ensureActiveTransaction();
        $this->ensureCopyOwnership($batch, $copy);
        $this->ensureEntityOwnership($copy, $entity);

        $changes = $this->resolveChanges(
            $entity,
            $before,
            $this->snapshot($entity)
        );

        if ($changes['old_values'] === []) {
            return null;
        }

        return $this->recordChange(
            $batch,
            $copy,
            $entity,
            PersonalCollectionChangeAction::Updated,
            $changes['old_values'],
            $changes['new_values']
        );
    }

    /**
     * Registreer het verwijderen van een persoonlijke entiteit.
     */
    public function recordDeletion(
        PersonalCollectionChangeBatch $batch,
        StampCopy|CollectibleCopy $copy,
        Model $entity
    ): PersonalCollectionChangeLog {
        return $this->recordChange(
            $batch,
            $copy,
            $entity,
            PersonalCollectionChangeAction::Deleted,
            $this->snapshot($entity),
            null
        );
    }

    /**
     * Rond de persoonlijke wijzigingsbatch af.
     */
    public function finalizeBatch(
        PersonalCollectionChangeBatch $batch
    ): void {
        $this->ensureActiveTransaction();

        if (! $batch->exists) {
            throw new LogicException(
                __('De persoonlijke wijzigingsbatch bestaat niet.')
            );
        }

        $uniqueCopies = $batch->logs()
            ->select('copy_type', 'copy_id')
            ->distinct()
            ->toBase();

        $copyCount = DB::query()
            ->fromSub($uniqueCopies, 'unique_copies')
            ->count();

        if ($copyCount === 0) {
            if (! $batch->delete()) {
                throw new RuntimeException(
                    __('De lege persoonlijke wijzigingsbatch kon niet worden verwijderd.')
                );
            }

            return;
        }

        if (! $batch->update(['copy_count' => $copyCount])) {
            throw new RuntimeException(
                __('De persoonlijke wijzigingsbatch kon niet worden afgerond.')
            );
        }
    }
}
