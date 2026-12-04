<?php

namespace App\Services\Accounting;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * §03-05: a posted document must stay explainable forever. The tax that was
 * actually applied (rule id, rate, taxable base, amount) is frozen next to the
 * document, so a later rule change never rewrites the history.
 */
class TaxSnapshotService
{
    /**
     * Freeze the tax applied by a posted invoice: one row per distinct rate.
     *
     * @param  array<int,array<string,mixed>>  $lines  PostingService::calculate() output
     * @return int rows written
     */
    public static function recordInvoice(
        int $tenantId,
        string $documentType,
        int $invoiceId,
        array $lines,
        string $date,
        ?object $rule = null,
    ): int {
        if (!Schema::hasTable('tax_snapshots')) {
            return 0;
        }

        $groups = [];
        foreach ($lines as $line) {
            $rate = round((float) ($line['tax_rate'] ?? 0), 4);
            $key = number_format($rate, 4, '.', '');
            $groups[$key] ??= ['rate' => $rate, 'base' => 0, 'tax' => 0];
            $groups[$key]['base'] += Money::toFils($line['net'] ?? 0);
            $groups[$key]['tax'] += Money::toFils($line['tax'] ?? 0);
        }

        $written = 0;
        foreach ($groups as $group) {
            if ($group['base'] === 0 && $group['tax'] === 0) {
                continue;
            }

            // Only attach the resolved rule when it is the rate that was applied.
            $ruleMatches = $rule !== null && abs((float) $rule->rate - $group['rate']) < 0.00005;

            DB::table('tax_snapshots')->insert([
                'tenant_id' => $tenantId,
                'document_type' => $documentType,
                'document_id' => $invoiceId,
                'tax_rule_id' => $ruleMatches ? ($rule->rule_id ?? null) : null,
                'tax_code' => $ruleMatches ? (string) $rule->code : ($group['rate'] > 0 ? 'VAT' : 'EXEMPT'),
                'category' => $ruleMatches ? (string) $rule->category : ($group['rate'] > 0 ? 'standard' : 'exempt'),
                'rate' => $group['rate'],
                'taxable_base' => Money::fromFils($group['base']),
                'tax_amount' => Money::fromFils($group['tax']),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $written++;
        }

        return $written;
    }

    /** @return Collection<int,object> the frozen tax explanation of one document */
    public static function explain(int $tenantId, string $documentType, int $documentId): Collection
    {
        if (!Schema::hasTable('tax_snapshots')) {
            return collect();
        }

        return DB::table('tax_snapshots')
            ->where('tenant_id', $tenantId)
            ->where('document_type', $documentType)
            ->where('document_id', $documentId)
            ->orderBy('rate')
            ->get();
    }

    /** Total tax frozen for a document type inside a date window (declaration support). */
    public static function taxTotal(int $tenantId, string $documentType, string $from, string $to): float
    {
        if (!Schema::hasTable('tax_snapshots')) {
            return 0.0;
        }

        $fils = (int) DB::table('tax_snapshots')
            ->where('tenant_id', $tenantId)
            ->where('document_type', $documentType)
            ->whereBetween('created_at', [$from . ' 00:00:00', $to . ' 23:59:59'])
            ->sum('tax_amount');

        return Money::fromFils($fils);
    }
}
