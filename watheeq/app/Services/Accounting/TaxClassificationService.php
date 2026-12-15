<?php

namespace App\Services\Accounting;

/**
 * FR-A6: Tax classification validation and input-tax recoverability split.
 */
class TaxClassificationService
{
    public const CLASSIFICATIONS = [
        'standard',
        'zero_rated',
        'exempt',
        'out_of_scope',
        'reverse_charge',
    ];

    /**
     * Validate that zero-rated or exempt lines carry an exemption reason.
     */
    public function assertLineValid(string $classification, ?int $reasonId, ?string $note = null): void
    {
        if (in_array($classification, ['zero_rated', 'exempt'], true) && $reasonId === null && empty($note)) {
            throw new AccountingException("Tax classification '{$classification}' requires an exemption reason.");
        }
    }

    /**
     * Split input tax into recoverable (input tax account) and non-recoverable (capitalised into cost).
     */
    public function splitInputTax(float $taxAmount, float $recoverablePct = 100.0): array
    {
        $totalFils = Money::toFils($taxAmount);
        $pct = max(0.0, min(100.0, $recoverablePct));
        $recoverableFils = (int) round($totalFils * ($pct / 100.0));
        $capitalisedFils = $totalFils - $recoverableFils;

        return [
            'recoverable' => Money::fromFils($recoverableFils),
            'capitalised' => Money::fromFils($capitalisedFils),
        ];
    }
}
