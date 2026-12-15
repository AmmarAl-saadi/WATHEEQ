<?php

namespace App\Services\Reporting;

use App\Services\Accounting\Money;
use Illuminate\Support\Facades\DB;

/**
 * G1 — read-only proof that the books agree with themselves.
 *
 * Three claims are checked and none of them trusts a cached column:
 *  1. the posted journal balances (total debit = total credit);
 *  2. every accounts.balance equals the net of its own posted lines;
 *  3. the stock, receivable and payable ledgers match the operational tables
 *     (products, contacts) that feed them.
 *
 * Nothing here writes. A repair command may use it as a gate before it commits.
 */
class LedgerAuditService
{
    /** @return array<string,mixed> */
    public function snapshot(int $tenantId): array
    {
        $totals = DB::table('journal_entry_lines as l')
            ->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
            ->where('j.tenant_id', $tenantId)
            ->whereIn('j.status', ['posted', 'reversed'])
            ->selectRaw('COALESCE(SUM(l.debit),0) as dr, COALESCE(SUM(l.credit),0) as cr, COUNT(*) as n')
            ->first();

        $ledger = [];
        $rows = DB::table('journal_entry_lines as l')
            ->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
            ->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('j.tenant_id', $tenantId)
            ->whereIn('j.status', ['posted', 'reversed'])
            ->groupBy('a.id', 'a.code', 'a.name', 'a.type')
            ->selectRaw('a.id as id, a.code as code, a.name as name, a.type as type,
                          COALESCE(SUM(l.debit),0) as dr, COALESCE(SUM(l.credit),0) as cr')
            ->get();

        foreach ($rows as $r) {
            $dr = (float) $r->dr;
            $cr = (float) $r->cr;
            $ledger[(int) $r->id] = Money::round(
                in_array($r->type, ['asset', 'expense'], true) ? $dr - $cr : $cr - $dr
            );
        }

        $accounts = [];
        $drift = 0.0;
        foreach (DB::table('accounts')->where('tenant_id', $tenantId)->orderBy('code')->get() as $acc) {
            $stored = Money::round((float) $acc->balance);
            $posted = $ledger[(int) $acc->id] ?? 0.0;
            $diff = Money::round($stored - $posted);
            if (abs($diff) > 0.0005) {
                $drift = Money::round($drift + abs($diff));
            }
            $accounts[] = [
                'code' => (string) $acc->code,
                'name' => (string) $acc->name,
                'type' => (string) $acc->type,
                'stored' => $stored,
                'ledger' => $posted,
                'diff' => $diff,
            ];
        }

        $ledgerOf = function (string $code) use ($accounts): float {
            foreach ($accounts as $a) {
                if ($a['code'] === $code) {
                    return $a['ledger'];
                }
            }

            return 0.0;
        };

        $stockValue = (float) DB::table('products')->where('tenant_id', $tenantId)
            ->selectRaw('COALESCE(SUM(quantity * cost_price),0) as v')->value('v');
        $receivable = (float) DB::table('contacts')->where('tenant_id', $tenantId)
            ->where('type', 'customer')->sum('balance');
        $payable = (float) DB::table('contacts')->where('tenant_id', $tenantId)
            ->where('type', 'supplier')->sum('balance');

        $debit = (float) $totals->dr;
        $credit = (float) $totals->cr;
        $balanced = abs($debit - $credit) < 0.0005;

        return [
            'lines' => (int) $totals->n,
            'debit' => Money::round($debit),
            'credit' => Money::round($credit),
            'balanced' => $balanced,
            'accounts' => $accounts,
            'drift' => $drift,
            'checks' => [
                ['label' => 'Inventory 105 vs stock value', 'ledger' => $ledgerOf('105'), 'operational' => Money::round($stockValue)],
                ['label' => 'Receivable 104 vs customer balances', 'ledger' => $ledgerOf('104'), 'operational' => Money::round($receivable)],
                ['label' => 'Payable 201 vs supplier balances', 'ledger' => $ledgerOf('201'), 'operational' => Money::round($payable)],
            ],
            'ok' => $balanced && $drift < 0.0005,
        ];
    }
}
