<?php

namespace App\Services;

use App\Models\CollectibleCopy;
use App\Models\StampCopy;
use InvalidArgumentException;

class PersonalCopyBulkSelectionService
{
    /**
     * Bepaal de gebruikersgebonden sessiesleutel.
     */
    private function sessionKey(int $userId, string $type): string
    {
        return "personal_copy_bulk_selection.{$type}.{$userId}";
    }

    /**
     * Normaliseer en valideer een lijst met exemplaar-ID's.
     *
     * @param  array<int, mixed>  $ids
     * @return array<int, int>
     */
    private function normalizeIds(array $ids): array
    {
        $normalized = [];

        foreach ($ids as $id) {
            if (
                ! is_int($id) && (
                    ! is_string($id) ||
                    ! ctype_digit($id)
                )
            ) {
                throw new InvalidArgumentException(
                    __('De selectie bevat een ongeldig exemplaar-ID.')
                );
            }

            $id = (int) $id;

            if ($id < 1) {
                throw new InvalidArgumentException(
                    __('De selectie bevat een ongeldig exemplaar-ID.')
                );
            }

            $normalized[] = $id;
        }

        return array_values(array_unique($normalized));
    }

    /**
     * Controleer of alle exemplaren bestaan en bij de gebruiker horen.
     *
     * De bestaande selectie wordt pas gewijzigd nadat alle ID's
     * succesvol zijn gevalideerd.
     *
     * @param  class-string<StampCopy|CollectibleCopy>  $modelClass
     * @param  array<int, int>  $ids
     * @return array<int, int>
     */
    private function validateOwnership(
        string $modelClass,
        int $userId,
        array $ids
    ): array {
        if ($userId < 1) {
            throw new InvalidArgumentException(
                __('De gebruiker is ongeldig.')
            );
        }

        if ($ids === []) {
            return [];
        }

        $existingIds = $modelClass::query()
            ->where('user_id', $userId)
            ->whereIn('id', $ids)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (count($existingIds) !== count($ids)) {
            throw new InvalidArgumentException(
                __('Een of meerdere persoonlijke exemplaren bestaan niet of behoren niet toe aan deze gebruiker.')
            );
        }

        return $ids;
    }

    /**
     * Haal bestaande geselecteerde exemplaren op.
     *
     * Verwijderde of niet langer aan de gebruiker gekoppelde
     * exemplaren worden automatisch uit de selectie verwijderd.
     *
     * @param  class-string<StampCopy|CollectibleCopy>  $modelClass
     * @return array<int, int>
     */
    private function getSelectedIds(
        string $modelClass,
        int $userId,
        string $type
    ): array {
        $key = $this->sessionKey($userId, $type);

        $selectedIds = session()->get($key, []);

        if ($selectedIds === []) {
            return [];
        }

        $selectedIds = $this->normalizeIds($selectedIds);

        $existingIds = $modelClass::query()
            ->where('user_id', $userId)
            ->whereIn('id', $selectedIds)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        // Behoud de oorspronkelijke selectievolgorde.
        $validIds = array_values(array_intersect(
            $selectedIds,
            $existingIds
        ));

        if ($validIds !== $selectedIds) {
            $this->store($userId, $type, $validIds);
        }

        return $validIds;
    }

    /**
     * Sla een selectie op zonder dubbele ID's.
     *
     * @param  array<int, int>  $ids
     */
    private function store(
        int $userId,
        string $type,
        array $ids
    ): void {
        session()->put(
            $this->sessionKey($userId, $type),
            array_values(array_unique($ids))
        );
    }

    /**
     * Voeg exemplaren toe aan een bestaande selectie.
     *
     * @param  class-string<StampCopy|CollectibleCopy>  $modelClass
     * @param  array<int, mixed>  $ids
     */
    private function add(
        string $modelClass,
        int $userId,
        string $type,
        array $ids
    ): void {
        $ids = $this->normalizeIds($ids);

        // Valideer eerst de volledige toevoeging.
        // Bij een fout blijft de bestaande selectie intact.
        $this->validateOwnership(
            $modelClass,
            $userId,
            $ids
        );

        $existingIds = $this->getSelectedIds(
            $modelClass,
            $userId,
            $type
        );

        $this->store(
            $userId,
            $type,
            array_merge($existingIds, $ids)
        );
    }

    /**
     * Verwijder exemplaren uit een bestaande selectie.
     *
     * @param  array<int, mixed>  $ids
     */
    private function remove(
        int $userId,
        string $type,
        array $ids
    ): void {
        $ids = $this->normalizeIds($ids);

        $existingIds = $this->getSelectionByType(
            $userId,
            $type
        );

        $this->store(
            $userId,
            $type,
            array_values(array_diff($existingIds, $ids))
        );
    }

    /**
     * Haal een selectie op aan de hand van het type.
     *
     * @return array<int, int>
     */
    private function getSelectionByType(
        int $userId,
        string $type
    ): array {
        return match ($type) {
            'stamp_copies' => $this->getSelectedStampCopyIds($userId),

            'collectible_copies' => $this->getSelectedCollectibleCopyIds($userId),

            default => throw new InvalidArgumentException(
                __('Onbekend type persoonlijk verzamelexemplaar.')
            ),
        };
    }

    /*
    |--------------------------------------------------------------------------
    | Persoonlijke postzegelexemplaren
    |--------------------------------------------------------------------------
    */

    /**
     * Voeg persoonlijke postzegelexemplaren toe aan de selectie.
     *
     * @param  array<int, mixed>  $ids
     */
    public function addStampCopies(int $userId, array $ids): void
    {
        $this->add(
            StampCopy::class,
            $userId,
            'stamp_copies',
            $ids
        );
    }

    /**
     * Haal geselecteerde persoonlijke postzegelexemplaren op.
     *
     * @return array<int, int>
     */
    public function getSelectedStampCopyIds(int $userId): array
    {
        return $this->getSelectedIds(
            StampCopy::class,
            $userId,
            'stamp_copies'
        );
    }

    /**
     * Tel geselecteerde persoonlijke postzegelexemplaren.
     */
    public function countStampCopies(int $userId): int
    {
        return count(
            $this->getSelectedStampCopyIds($userId)
        );
    }

    /**
     * Verwijder postzegelexemplaren uit de selectie.
     *
     * @param  array<int, mixed>  $ids
     */
    public function removeStampCopies(int $userId, array $ids): void
    {
        $this->remove(
            $userId,
            'stamp_copies',
            $ids
        );
    }

    /**
     * Wis de volledige postzegelexemplaarselectie.
     */
    public function clearStampCopies(int $userId): void
    {
        session()->forget(
            $this->sessionKey($userId, 'stamp_copies')
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Persoonlijke verzamelexemplaren
    |--------------------------------------------------------------------------
    */

    /**
     * Voeg persoonlijke verzamelexemplaren toe aan de selectie.
     *
     * @param  array<int, mixed>  $ids
     */
    public function addCollectibleCopies(int $userId, array $ids): void
    {
        $this->add(
            CollectibleCopy::class,
            $userId,
            'collectible_copies',
            $ids
        );
    }

    /**
     * Haal geselecteerde persoonlijke verzamelexemplaren op.
     *
     * @return array<int, int>
     */
    public function getSelectedCollectibleCopyIds(int $userId): array
    {
        return $this->getSelectedIds(
            CollectibleCopy::class,
            $userId,
            'collectible_copies'
        );
    }

    /**
     * Tel geselecteerde persoonlijke verzamelexemplaren.
     */
    public function countCollectibleCopies(int $userId): int
    {
        return count(
            $this->getSelectedCollectibleCopyIds($userId)
        );
    }

    /**
     * Verwijder verzamelexemplaren uit de selectie.
     *
     * @param  array<int, mixed>  $ids
     */
    public function removeCollectibleCopies(
        int $userId,
        array $ids
    ): void {
        $this->remove(
            $userId,
            'collectible_copies',
            $ids
        );
    }

    /**
     * Wis de volledige verzamelexemplaarselectie.
     */
    public function clearCollectibleCopies(int $userId): void
    {
        session()->forget(
            $this->sessionKey($userId, 'collectible_copies')
        );
    }
}
