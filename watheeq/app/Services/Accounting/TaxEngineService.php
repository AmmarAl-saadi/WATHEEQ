<?php

namespace App\Services\Accounting;

use Illuminate\Support\Facades\DB;

class TaxEngineService
{
    public static function resolveRule(int $tenantId, string $code, string $date): ?object
    {
        return DB::table('tax_rules')
            ->join('tax_codes', 'tax_rules.tax_code_id', '=', 'tax_codes.id')
            ->where('tax_codes.tenant_id', $tenantId)
            ->where('tax_codes.code', $code)
            ->where('tax_rules.is_active', true)
            ->where('tax_rules.effective_from', '<=', $date)
            ->where(function ($q) use ($date) {
                $q->whereNull('tax_rules.effective_to')
                  ->orWhere('tax_rules.effective_to', '>=', $date);
            })
            ->orderByDesc('tax_rules.effective_from')
            ->select('tax_codes.code', 'tax_codes.category', 'tax_rules.rate', 'tax_rules.id as rule_id')
            ->first();
    }

    public static function calculate(float $amount, float $ratePercent, bool $inclusive = false): array
    {
        if ($ratePercent <= 0) {
            return ['net' => round($amount, 3), 'tax' => 0.0, 'gross' => round($amount, 3)];
        }

        $r = $ratePercent / 100.0;
        if ($inclusive) {
            $net = round($amount / (1 + $r), 3);
            $tax = round($amount - $net, 3);
            return ['net' => $net, 'tax' => $tax, 'gross' => round($amount, 3)];
        }

        $net = round($amount, 3);
        $tax = round($net * $r, 3);
        return ['net' => $net, 'tax' => $tax, 'gross' => round($net + $tax, 3)];
    }
}
