<?php

namespace App\Services;

use App\Models\AcquisitionMethod;
use App\Models\Collectible;
use App\Models\Condition;
use App\Models\GumCondition;
use App\Models\PersonalCollectionChangeLog;
use App\Models\Stamp;
use Illuminate\Support\Number;

class PersonalCollectionHistoryPresentationService
{
    /**
     * Cache van referentiewaarden binnen deze service-instantie.
     *
     * @var array<string, string>
     */
    private array $referenceLabels = [];

    /**
     * Geef een vertaalbare veldnaam terug.
     */
    public function fieldLabel(string $field): string
    {
        return match ($field) {
            'stamp_id' => __('Postzegel'),
            'collectible_id' => __('Verzamelobject'),
            'condition_id' => __('Conditie'),
            'quantity' => __('Aantal'),
            'acquisition_date' => __('Aankoopdatum'),
            'purchase_price' => __('Aankoopprijs'),
            'purchase_currency' => __('Aankoopvaluta'),
            'acquisition_method' => __('Verkrijgingswijze'),
            'watermark' => __('Watermerk'),
            'perforation' => __('Tanding'),
            'gum_condition' => __('Gomconditie'),
            'is_variant' => __('Bijzondere variant / afwijking'),
            'variant_description' => __('Beschrijving van de afwijking'),
            'notes' => __('Opmerkingen'),

            'path' => __('Bestandspad'),
            'image_type' => __('Afbeeldingstype'),
            'alt_text' => __('Alternatieve tekst'),
            'is_primary' => __('Primaire afbeelding'),

            'valuation_date' => __('Waarderingsdatum'),
            'value' => __('Waarde'),
            'currency' => __('Valuta'),
            'source' => __('Bron'),

            'locale' => __('Taal'),

            default => __('Onbekend veld (:field)', ['field' => $field]),
        };
    }

    /**
     * Formatteer een historische waarde voor weergave.
     */
    public function formatValue(
        string $field,
        mixed $value
    ): ?string {
        if ($value === null || $value === '') {
            return null;
        }

        return match ($field) {
            'stamp_id',
            'collectible_id',
            'condition_id',
            'acquisition_method',
            'gum_condition' => $this->formatReference($field, $value),

            'acquisition_date',
            'valuation_date' => $this->formatDate($value),

            'purchase_price',
            'value' => $this->formatDecimal($value),

            'is_variant',
            'is_primary' => $this->formatBoolean($value),

            'image_type' => $this->formatImageType($value),

            'locale' => $this->formatLocale($value),

            default => $this->formatRawValue($value),
        };
    }

    /**
     * Maak de presentatiegegevens van een wijzigingslog.
     *
     * @return array<int, array{
     *     field: string,
     *     label: string,
     *     old_value: string|null,
     *     new_value: string|null
     * }>
     */
    public function changeRows(
        PersonalCollectionChangeLog $log
    ): array {
        $oldValues = $log->old_values ?? [];
        $newValues = $log->new_values ?? [];

        $fields = array_unique([
            ...array_keys($oldValues),
            ...array_keys($newValues),
        ]);

        $rows = [];

        foreach ($fields as $field) {
            $field = (string) $field;

            $rows[] = [
                'field' => $field,
                'label' => $this->fieldLabel($field),
                'old_value' => $this->formatValue(
                    $field,
                    $oldValues[$field] ?? null
                ),
                'new_value' => $this->formatValue(
                    $field,
                    $newValues[$field] ?? null
                ),
            ];
        }

        return $rows;
    }

    /**
     * Formatteer een verwijzing naar een referentiemodel.
     *
     * Behoud altijd het oorspronkelijke ID of de oorspronkelijke slug.
     */
    private function formatReference(
        string $field,
        mixed $value
    ): string {
        if (! is_string($value) && ! is_int($value)) {
            return $this->formatRawValue($value);
        }

        $identifier = (string) $value;

        $cacheKey = implode(':', [
            app()->getLocale(),
            (string) config('app.fallback_locale', 'nl'),
            $field,
            $identifier,
        ]);

        if (array_key_exists($cacheKey, $this->referenceLabels)) {
            return $this->referenceLabels[$cacheKey];
        }

        $name = match ($field) {
            'stamp_id' => $this->resolveStampName($identifier),

            'collectible_id' => $this->resolveCollectibleName(
                $identifier
            ),

            'condition_id' => $this->resolveConditionName(
                $identifier
            ),

            'acquisition_method' => $this->resolveAcquisitionMethodName(
                $identifier
            ),

            'gum_condition' => $this->resolveGumConditionName(
                $identifier
            ),

            default => null,
        };

        $label = $name !== null && $name !== ''
            ? $name.' ('.$identifier.')'
            : $identifier;

        return $this->referenceLabels[$cacheKey] = $label;
    }

    /**
     * Zoek de actuele naam van een algemene postzegel op.
     */
    private function resolveStampName(string $id): ?string
    {
        if (! ctype_digit($id)) {
            return null;
        }

        $stamp = Stamp::query()
            ->with('translations')
            ->find($id);

        if ($stamp === null) {
            return null;
        }

        $translation = $stamp->translationWithFallback();

        return $translation->name ?? $stamp->name;
    }

    /**
     * Zoek de actuele naam van een algemeen verzamelobject op.
     */
    private function resolveCollectibleName(string $id): ?string
    {
        if (! ctype_digit($id)) {
            return null;
        }

        return Collectible::query()
            ->find($id)
            ?->name;
    }

    /**
     * Zoek de actuele vertaling van een conditie op.
     */
    private function resolveConditionName(string $id): ?string
    {
        if (! ctype_digit($id)) {
            return null;
        }

        $condition = Condition::query()->find($id);

        if ($condition === null) {
            return null;
        }

        $translation = $condition->translationWithFallback();

        return $translation->name ?? $condition->slug;
    }

    /**
     * Zoek de actuele vertaling van een verkrijgingswijze op.
     */
    private function resolveAcquisitionMethodName(
        string $slug
    ): ?string {
        return AcquisitionMethod::query()
            ->where('slug', $slug)
            ->first()
            ?->translationWithFallback()
            ?->name;
    }

    /**
     * Zoek de actuele vertaling van een gomconditie op.
     */
    private function resolveGumConditionName(
        string $slug
    ): ?string {
        return GumCondition::query()
            ->where('slug', $slug)
            ->first()
            ?->translationWithFallback()
            ?->name;
    }

    /**
     * Formatteer een kalenderdatum zonder tijdzoneconversie.
     */
    private function formatDate(mixed $value): string
    {
        if (! is_string($value)) {
            return $this->formatRawValue($value);
        }

        if (
            preg_match(
                '/^(\d{4})-(\d{2})-(\d{2})$/D',
                $value,
                $matches
            ) !== 1
        ) {
            return $value;
        }

        if (! checkdate(
            (int) $matches[2],
            (int) $matches[3],
            (int) $matches[1]
        )) {
            return $value;
        }

        return $matches[3].'-'.$matches[2].'-'.$matches[1];
    }

    /**
     * Formatteer een decimale waarde volgens de actieve taal.
     */
    private function formatDecimal(mixed $value): string
    {
        if (! is_numeric($value)) {
            return $this->formatRawValue($value);
        }

        $formatted = Number::format(
            (float) $value,
            precision: 2,
            locale: app()->getLocale()
        );

        return $formatted !== false
            ? $formatted
            : $this->formatRawValue($value);
    }

    /**
     * Formatteer een historische boolean.
     */
    private function formatBoolean(mixed $value): string
    {
        return match ($value) {
            true, 1, '1' => __('Ja'),
            false, 0, '0' => __('Nee'),

            default => $this->formatRawValue($value),
        };
    }

    /**
     * Formatteer een afbeeldingstype.
     */
    private function formatImageType(mixed $value): string
    {
        return match ($value) {
            'front' => __('Voorzijde'),
            'back' => __('Achterzijde'),
            'detail' => __('Detail'),

            default => $this->formatRawValue($value),
        };
    }

    /**
     * Formatteer een taalcode.
     */
    private function formatLocale(mixed $value): string
    {
        return match ($value) {
            'nl' => __('Nederlands').' (nl)',
            'en' => __('Engels').' (en)',
            'de' => __('Duits').' (de)',
            'fr' => __('Frans').' (fr)',
            'es' => __('Spaans').' (es)',

            default => $this->formatRawValue($value),
        };
    }

    /**
     * Behoud onbekende historische waarden.
     */
    private function formatRawValue(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? __('Ja') : __('Nee');
        }

        if (is_scalar($value)) {
            return (string) $value;
        }

        if ($value === null) {
            return '';
        }

        $encoded = json_encode(
            $value,
            JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES
                | JSON_PRETTY_PRINT
                | JSON_INVALID_UTF8_SUBSTITUTE
        );

        return $encoded !== false
            ? $encoded
            : __('Onbekende waarde');
    }
}
