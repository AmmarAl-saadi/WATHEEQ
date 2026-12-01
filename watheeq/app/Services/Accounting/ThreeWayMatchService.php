<?php

namespace App\Services\Accounting;

class ThreeWayMatchService
{
    public static function match(
        float $poQty,
        float $grnQty,
        float $invQty,
        float $poPrice,
        float $invPrice,
        float $tolerancePercent = 2.0
    ): array {
        $qtyMatched = abs($invQty - $grnQty) <= 0.0001 && $invQty <= $poQty + 0.0001;
        $priceDiffPct = $poPrice > 0 ? (abs($invPrice - $poPrice) / $poPrice) * 100.0 : 0.0;
        $priceMatched = $priceDiffPct <= $tolerancePercent;

        return [
            'matched' => $qtyMatched && $priceMatched,
            'qty_matched' => $qtyMatched,
            'price_matched' => $priceMatched,
            'price_variance_pct' => round($priceDiffPct, 2),
        ];
    }
}
