<?php

namespace App\Services;

use App\Data\TimestampCorrection\TimestampHistoricalEvidence;

class TimestampEvidenceVerificationService
{
    public function verify(
        TimestampHistoricalEvidence $historicalEvidence
    ): bool {
        // Zonder onafhankelijke verificatiemethode wordt geen bewijs geaccepteerd.
        return false;
    }
}
