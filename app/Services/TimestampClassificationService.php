<?php

namespace App\Services;

use App\Data\TimestampCorrection\TimestampConversionResult;
use App\Data\TimestampCorrection\TimestampCorrectionProposal;
use App\Data\TimestampCorrection\TimestampHistoricalEvidence;
use App\Data\TimestampCorrection\TimestampInventoryItem;
use App\Enums\TimestampCorrectionClassification;
use InvalidArgumentException;

class TimestampClassificationService
{
    public function __construct(
        private readonly TimestampConversionService $conversionService,
        private readonly TimestampEvidenceVerificationService $evidenceVerificationService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    private function createEvidence(): array
    {
        return [
            'schema_version' => 1,
            'sources' => [],
            'environment' => [],
            'identity_checks' => [],
            'candidate_interpretations' => [],
            'chronology_checks' => [],
            'contradictions' => [],
            'limitations' => [],
            'assessment' => [],
        ];
    }

    private function classifyEmpty(
        TimestampInventoryItem $inventoryItem
    ): TimestampCorrectionProposal {
        $reason = __('De oorspronkelijke timestamp is leeg.');

        $evidence = $this->createEvidence();

        $evidence['assessment'] = [
            'classification' => TimestampCorrectionClassification::Empty->value,
            'reason' => $reason,
        ];

        return new TimestampCorrectionProposal(
            inventoryItem: $inventoryItem,
            classification: TimestampCorrectionClassification::Empty,
            sourceTimezone: null,
            historicalLocalTime: null,
            historicalOffsetSeconds: null,
            proposedUtc: null,
            proposedUnixTimestamp: null,
            differenceSeconds: null,
            isAmbiguous: false,
            reason: $reason,
            evidence: $evidence,
        );
    }

    private function classifyWithoutSourceTimezone(
        TimestampInventoryItem $inventoryItem
    ): TimestampCorrectionProposal {
        $reason = __('Er is geen historische tijdzone vastgesteld.');

        $evidence = $this->createEvidence();

        $evidence['limitations'][] = $reason;

        $evidence['assessment'] = [
            'classification' => TimestampCorrectionClassification::Uncertain->value,
            'reason' => $reason,
        ];

        return new TimestampCorrectionProposal(
            inventoryItem: $inventoryItem,
            classification: TimestampCorrectionClassification::Uncertain,
            sourceTimezone: null,
            historicalLocalTime: null,
            historicalOffsetSeconds: null,
            proposedUtc: null,
            proposedUnixTimestamp: null,
            differenceSeconds: null,
            isAmbiguous: false,
            reason: $reason,
            evidence: $evidence,
        );
    }

    private function classifyAmbiguous(
        TimestampInventoryItem $inventoryItem,
        TimestampConversionResult $conversion,
        ?TimestampHistoricalEvidence $historicalEvidence = null
    ): TimestampCorrectionProposal {
        $reason = __('De historische kloktijd heeft meerdere mogelijke interpretaties.');

        $evidence = $historicalEvidence !== null
            ? $this->createHistoricalEvidence($historicalEvidence)
            : $this->createEvidence();

        $evidence['candidate_interpretations'] = $conversion->candidateInterpretations;

        if ($historicalEvidence !== null) {
            $evidence['candidate_interpretations'][] = [
                'utc' => $historicalEvidence->verifiedUtc,
                'unix_timestamp' => $historicalEvidence->verifiedUnixTimestamp,
                'independently_verified' => false,
            ];
        }

        $evidence['limitations'][] = $reason;

        $evidence['assessment'] = [
            'classification' => TimestampCorrectionClassification::Ambiguous->value,
            'reason' => $reason,
        ];

        return new TimestampCorrectionProposal(
            inventoryItem: $inventoryItem,
            classification: TimestampCorrectionClassification::Ambiguous,
            sourceTimezone: $conversion->sourceTimezone,
            historicalLocalTime: $conversion->historicalLocalTime,
            historicalOffsetSeconds: $conversion->historicalOffsetSeconds,
            proposedUtc: null,
            proposedUnixTimestamp: null,
            differenceSeconds: null,
            isAmbiguous: true,
            reason: $reason,
            evidence: $evidence,
        );
    }

    private function classifyWithoutConclusiveEvidence(
        TimestampInventoryItem $inventoryItem,
        TimestampConversionResult $conversion
    ): TimestampCorrectionProposal {
        $reason = __('Er is onvoldoende historisch bewijs om de juistheid van de timestamp vast te stellen.');

        $evidence = $this->createEvidence();

        $evidence['candidate_interpretations'] = [
            [
                'source_timezone' => $conversion->sourceTimezone,
                'proposed_utc' => $conversion->proposedUtc,
                'proposed_unix_timestamp' => $conversion->proposedUnixTimestamp,
                'difference_seconds' => $conversion->differenceSeconds,
            ],
        ];

        $evidence['limitations'][] = $reason;

        $evidence['assessment'] = [
            'classification' => TimestampCorrectionClassification::Uncertain->value,
            'reason' => $reason,
        ];

        return new TimestampCorrectionProposal(
            inventoryItem: $inventoryItem,
            classification: TimestampCorrectionClassification::Uncertain,
            sourceTimezone: $conversion->sourceTimezone,
            historicalLocalTime: $conversion->historicalLocalTime,
            historicalOffsetSeconds: $conversion->historicalOffsetSeconds,
            proposedUtc: null,
            proposedUnixTimestamp: null,
            differenceSeconds: null,
            isAmbiguous: false,
            reason: $reason,
            evidence: $evidence,
        );
    }

    private function hasBlockingEvidenceFindings(
        TimestampHistoricalEvidence $historicalEvidence
    ): bool {
        if ($historicalEvidence->contradictions !== []) {
            return true;
        }

        foreach ($historicalEvidence->identityChecks as $check) {
            if ($check['passed'] === false) {
                return true;
            }
        }

        foreach ($historicalEvidence->chronologyChecks as $check) {
            if ($check['passed'] === false) {
                return true;
            }
        }

        return false;
    }

    private function hasConclusiveEvidenceSource(
        TimestampHistoricalEvidence $historicalEvidence
    ): bool {
        foreach ($historicalEvidence->sources as $source) {
            if ($source['reliability'] === 'conclusive') {
                return true;
            }
        }

        return false;
    }

    private function hasVerifiedHistoricalEvidence(
        TimestampHistoricalEvidence $historicalEvidence
    ): bool {
        if ($this->hasBlockingEvidenceFindings($historicalEvidence)) {
            return false;
        }

        if (! $this->hasConclusiveEvidenceSource($historicalEvidence)) {
            return false;
        }

        return $this->evidenceVerificationService->verify(
            $historicalEvidence
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function createHistoricalEvidence(
        TimestampHistoricalEvidence $historicalEvidence
    ): array {
        $evidence = $this->createEvidence();

        $evidence['sources'] = $historicalEvidence->sources;
        $evidence['identity_checks'] = $historicalEvidence->identityChecks;
        $evidence['chronology_checks'] = $historicalEvidence->chronologyChecks;
        $evidence['contradictions'] = $historicalEvidence->contradictions;
        $evidence['limitations'] = $historicalEvidence->limitations;

        return $evidence;
    }

    private function classifyUnverifiedHistoricalEvidence(
        TimestampInventoryItem $inventoryItem,
        TimestampHistoricalEvidence $historicalEvidence,
        ?TimestampConversionResult $conversion = null
    ): TimestampCorrectionProposal {
        $reason = __('De aangeleverde historische bewijsvoering kon niet onafhankelijk worden geverifieerd.');

        $evidence = $this->createHistoricalEvidence($historicalEvidence);

        $evidence['candidate_interpretations'][] = [
            'utc' => $historicalEvidence->verifiedUtc,
            'unix_timestamp' => $historicalEvidence->verifiedUnixTimestamp,
            'independently_verified' => false,
        ];

        if ($conversion !== null) {
            $evidence['candidate_interpretations'][] = [
                'source_timezone' => $conversion->sourceTimezone,
                'proposed_utc' => $conversion->proposedUtc,
                'proposed_unix_timestamp' => $conversion->proposedUnixTimestamp,
                'difference_seconds' => $conversion->differenceSeconds,
                'independently_verified' => false,
            ];
        }

        $evidence['limitations'][] = $reason;

        $evidence['assessment'] = [
            'classification' => TimestampCorrectionClassification::Uncertain->value,
            'reason' => $reason,
        ];

        return new TimestampCorrectionProposal(
            inventoryItem: $inventoryItem,
            classification: TimestampCorrectionClassification::Uncertain,
            sourceTimezone: $conversion?->sourceTimezone,
            historicalLocalTime: $conversion?->historicalLocalTime,
            historicalOffsetSeconds: $conversion?->historicalOffsetSeconds,
            proposedUtc: null,
            proposedUnixTimestamp: null,
            differenceSeconds: null,
            isAmbiguous: false,
            reason: $reason,
            evidence: $evidence,
        );
    }

    private function classifyVerifiedHistoricalEvidence(
        TimestampInventoryItem $inventoryItem,
        TimestampHistoricalEvidence $historicalEvidence
    ): TimestampCorrectionProposal {
        $differenceSeconds = $historicalEvidence->verifiedUnixTimestamp
            - $inventoryItem->originalUnixTimestamp;

        if ($differenceSeconds === 0) {
            return $this->classifyAlreadyCorrect(
                $inventoryItem,
                $historicalEvidence
            );
        }

        return $this->classifyCorrectionRequired(
            $inventoryItem,
            $historicalEvidence
        );
    }

    private function classifyAlreadyCorrect(
        TimestampInventoryItem $inventoryItem,
        TimestampHistoricalEvidence $historicalEvidence
    ): TimestampCorrectionProposal {
        $reason = __('De oorspronkelijke timestamp komt overeen met het onafhankelijk geverifieerde tijdstip.');

        $evidence = $this->createHistoricalEvidence($historicalEvidence);

        $evidence['assessment'] = [
            'classification' => TimestampCorrectionClassification::AlreadyCorrect->value,
            'independently_verified' => true,
            'reason' => $reason,
        ];

        return new TimestampCorrectionProposal(
            inventoryItem: $inventoryItem,
            classification: TimestampCorrectionClassification::AlreadyCorrect,
            sourceTimezone: null,
            historicalLocalTime: null,
            historicalOffsetSeconds: null,
            proposedUtc: null,
            proposedUnixTimestamp: null,
            differenceSeconds: null,
            isAmbiguous: false,
            reason: $reason,
            evidence: $evidence,
        );
    }

    private function classifyCorrectionRequired(
        TimestampInventoryItem $inventoryItem,
        TimestampHistoricalEvidence $historicalEvidence
    ): TimestampCorrectionProposal {
        if (
            $historicalEvidence->verifiedUnixTimestamp < 1
            || $historicalEvidence->verifiedUnixTimestamp > 2147483647
        ) {
            throw new InvalidArgumentException(
                __('Het geverifieerde tijdstip valt buiten het ondersteunde MariaDB-timestampbereik.')
            );
        }

        $reason = __('De oorspronkelijke timestamp wijkt af van het onafhankelijk geverifieerde tijdstip.');

        $evidence = $this->createHistoricalEvidence($historicalEvidence);

        $evidence['assessment'] = [
            'classification' => TimestampCorrectionClassification::CorrectionRequired->value,
            'independently_verified' => true,
            'reason' => $reason,
        ];

        return new TimestampCorrectionProposal(
            inventoryItem: $inventoryItem,
            classification: TimestampCorrectionClassification::CorrectionRequired,
            sourceTimezone: null,
            historicalLocalTime: null,
            historicalOffsetSeconds: null,
            proposedUtc: $historicalEvidence->verifiedUtc,
            proposedUnixTimestamp: $historicalEvidence->verifiedUnixTimestamp,
            differenceSeconds: $historicalEvidence->verifiedUnixTimestamp
                - $inventoryItem->originalUnixTimestamp,
            isAmbiguous: false,
            reason: $reason,
            evidence: $evidence,
        );
    }

    public function classify(
        TimestampInventoryItem $inventoryItem,
        ?string $sourceTimezone = null,
        ?TimestampHistoricalEvidence $historicalEvidence = null
    ): TimestampCorrectionProposal {
        if (
            $historicalEvidence !== null
                        && (array) $historicalEvidence->inventoryItem !== (array) $inventoryItem
        ) {
            throw new InvalidArgumentException(
                __('De historische bewijsvoering hoort niet bij de oorspronkelijke timestamp.')
            );
        }

        if ($inventoryItem->originalUnixTimestamp === null) {
            return $this->classifyEmpty($inventoryItem);
        }

        if ($sourceTimezone === null) {
            if ($historicalEvidence !== null) {
                if ($this->hasVerifiedHistoricalEvidence($historicalEvidence)) {
                    return $this->classifyVerifiedHistoricalEvidence(
                        $inventoryItem,
                        $historicalEvidence
                    );
                }

                return $this->classifyUnverifiedHistoricalEvidence(
                    $inventoryItem,
                    $historicalEvidence
                );
            }

            return $this->classifyWithoutSourceTimezone($inventoryItem);
        }

        $conversion = $this->conversionService->convert(
            $inventoryItem->originalUnixTimestamp,
            $sourceTimezone
        );

        if ($conversion->isNonexistent) {
            throw new InvalidArgumentException(
                __('De historische kloktijd bestaat niet binnen de opgegeven tijdzone.')
            );
        }

        if ($conversion->isAmbiguous) {
            return $this->classifyAmbiguous(
                $inventoryItem,
                $conversion,
                $historicalEvidence
            );
        }

        if ($historicalEvidence !== null) {
            if ($this->hasVerifiedHistoricalEvidence($historicalEvidence)) {
                return $this->classifyVerifiedHistoricalEvidence(
                    $inventoryItem,
                    $historicalEvidence
                );
            }

            return $this->classifyUnverifiedHistoricalEvidence(
                $inventoryItem,
                $historicalEvidence,
                $conversion
            );
        }

        return $this->classifyWithoutConclusiveEvidence(
            $inventoryItem,
            $conversion
        );
    }
}
