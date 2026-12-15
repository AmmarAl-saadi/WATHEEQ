<?php

namespace App\Services\Accounting;

use Illuminate\Support\Facades\DB;

/**
 * §02-05 — statements are derived from posted journal lines, never from a cached
 * balance column, so a back-dated entry or a reversal lands in the right period.
 *
 * Amounts are returned in the account's natural presentation side and in the
 * tenant currency units (3 decimals), ready to print.
 */
class FinancialStatementService
{
    private const CASH_ROLES = ['cash', 'bank', 'cheques_in'];

    /**
     * Raw debit/credit totals per account for a window.
     *
     * @return array<int,object{account_id:int,code:string,name:string,type:string,debit:float,credit:float}>
     */
    public function movements(int $tenantId, ?string $from = null, ?string $to = null): array
    {
        $q = DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'l.journal_entry_id', '=', 'e.id')
            ->join('accounts as a', 'l.account_id', '=', 'a.id')
            ->where('e.tenant_id', $tenantId)
            ->where('a.tenant_id', $tenantId);

        if ($to) {
            $q->where('e.date', '<=', $to);
        }
        if ($from) {
            $q->where('e.date', '>=', $from);
        }

        $rows = $q->groupBy('a.id', 'a.code', 'a.name', 'a.type')
            ->selectRaw('a.id as account_id, a.code as code, a.name as name, a.type as type,
                         COALESCE(SUM(l.debit),0) as debit, COALESCE(SUM(l.credit),0) as credit')
            ->orderBy('a.code')
            ->get();

        return $rows->map(function ($r) {
            $r->debit = (float) $r->debit;
            $r->credit = (float) $r->credit;

            return $r;
        })->all();
    }

    /**
     * Statement of financial position as of a date.
     *
     * Equity includes the profit of the current open period, because the
     * year-end close has not moved it to retained earnings yet; without it the
     * statement would not balance on any day except the closing day.
     *
     * @return array{as_of:string,assets:array,liabilities:array,equity:array,totals:array,balanced:bool}
     */
    public function balanceSheet(int $tenantId, ?string $asOf = null): array
    {
        $asOf = $asOf ?: date('Y-m-d');
        $movements = $this->movements($tenantId, null, $asOf);

        $assets = $liabilities = $equity = [];
        $revenue = $expense = 0.0;

        foreach ($movements as $m) {
            $raw = $m->debit - $m->credit;
            switch ($m->type) {
                case 'asset':
                    if (abs($raw) >= 0.0005) {
                        $assets[] = $this->line($m, $raw);
                    }
                    break;
                case 'liability':
                    if (abs($raw) >= 0.0005) {
                        $liabilities[] = $this->line($m, -$raw);
                    }
                    break;
                case 'equity':
                    if (abs($raw) >= 0.0005) {
                        $equity[] = $this->line($m, -$raw);
                    }
                    break;
                case 'revenue':
                    $revenue += -$raw;
                    break;
                case 'expense':
                    $expense += $raw;
                    break;
            }
        }

        $profit = Money::round($revenue - $expense);
        if (abs($profit) >= 0.0005) {
            $equity[] = [
                'code' => '—',
                'name' => t('أرباح الفترة غير الموزعة (حتى :date)', ['date' => $asOf]),
                'amount' => $profit,
            ];
        }

        $totalAssets = Money::round(array_sum(array_column($assets, 'amount')));
        $totalLiabilities = Money::round(array_sum(array_column($liabilities, 'amount')));
        $totalEquity = Money::round(array_sum(array_column($equity, 'amount')));

        return [
            'as_of' => $asOf,
            'assets' => $assets,
            'liabilities' => $liabilities,
            'equity' => $equity,
            'totals' => [
                'assets' => $totalAssets,
                'liabilities' => $totalLiabilities,
                'equity' => $totalEquity,
                'liabilities_and_equity' => Money::round($totalLiabilities + $totalEquity),
                'difference' => Money::round($totalAssets - $totalLiabilities - $totalEquity),
            ],
            'balanced' => abs($totalAssets - $totalLiabilities - $totalEquity) < 0.0005,
        ];
    }

    /**
     * Income statement for a closed window. Retained-earnings postings are
     * excluded by type, so a year-end close does not double count profit.
     *
     * @return array{from:string,to:string,revenue:array,expenses:array,net:float}
     */
    public function incomeStatement(int $tenantId, ?string $from = null, ?string $to = null): array
    {
        $from = $from ?: date('Y-01-01');
        $to = $to ?: date('Y-m-d');

        $revenue = $expenses = [];
        $totalRevenue = $totalExpenses = 0.0;

        foreach ($this->movements($tenantId, $from, $to) as $m) {
            $raw = $m->debit - $m->credit;
            if ($m->type === 'revenue') {
                $amount = Money::round(-$raw);
                if (abs($amount) >= 0.0005) {
                    $revenue[] = $this->line($m, $amount);
                    $totalRevenue += $amount;
                }
            } elseif ($m->type === 'expense') {
                $amount = Money::round($raw);
                if (abs($amount) >= 0.0005) {
                    $expenses[] = $this->line($m, $amount);
                    $totalExpenses += $amount;
                }
            }
        }

        return [
            'from' => $from,
            'to' => $to,
            'revenue' => $revenue,
            'expenses' => $expenses,
            'totals' => [
                'revenue' => Money::round($totalRevenue),
                'expenses' => Money::round($totalExpenses),
                'net' => Money::round($totalRevenue - $totalExpenses),
            ],
        ];
    }

    /**
     * Cash flow, derived from the entries that actually moved a cash/bank
     * account. Classification uses the source document that produced the entry,
     * which is the only reliable signal the ledger carries.
     *
     * @return array{from:string,to:string,operating:array,investing:array,financing:array,opening:float,closing:float,net:float}
     */
    public function cashFlow(int $tenantId, ?string $from = null, ?string $to = null): array
    {
        $from = $from ?: date('Y-01-01');
        $to = $to ?: date('Y-m-d');
        $cashIds = $this->cashAccountIds($tenantId);

        $empty = ['from' => $from, 'to' => $to, 'operating' => [], 'investing' => [], 'financing' => [],
            'opening' => 0.0, 'closing' => 0.0, 'net' => 0.0];

        if ($cashIds === []) {
            return $empty;
        }

        $opening = 0.0;
        foreach ($this->movements($tenantId, null, date('Y-m-d', strtotime($from . ' -1 day'))) as $m) {
            if (in_array((int) $m->account_id, $cashIds, true)) {
                $opening += $m->debit - $m->credit;
            }
        }

        $buckets = ['operating' => [], 'investing' => [], 'financing' => []];
        $totals = ['operating' => 0.0, 'investing' => 0.0, 'financing' => 0.0];

        $entries = DB::table('journal_entries as e')
            ->join('journal_entry_lines as l', 'l.journal_entry_id', '=', 'e.id')
            ->where('e.tenant_id', $tenantId)
            ->whereBetween('e.date', [$from, $to])
            ->whereIn('l.account_id', $cashIds)
            ->groupBy('e.id', 'e.entry_no', 'e.date', 'e.narration', 'e.source_type')
            ->selectRaw('e.id, e.entry_no, e.date, e.narration, e.source_type,
                         COALESCE(SUM(l.debit - l.credit),0) as net')
            ->orderBy('e.date')
            ->orderBy('e.id')
            ->get();

        foreach ($entries as $entry) {
            $amount = Money::round((float) $entry->net);
            if (abs($amount) < 0.0005) {
                continue;
            }
            $bucket = $this->classify((string) ($entry->source_type ?? 'manual'), (int) $entry->id, $tenantId);
            $buckets[$bucket][] = [
                'date' => $entry->date,
                'entry_no' => $entry->entry_no,
                'narration' => $entry->narration,
                'source_type' => $entry->source_type,
                'amount' => $amount,
            ];
            $totals[$bucket] += $amount;
        }

        $net = Money::round($totals['operating'] + $totals['investing'] + $totals['financing']);

        return [
            'from' => $from,
            'to' => $to,
            'operating' => $buckets['operating'],
            'investing' => $buckets['investing'],
            'financing' => $buckets['financing'],
            'totals' => [
                'operating' => Money::round($totals['operating']),
                'investing' => Money::round($totals['investing']),
                'financing' => Money::round($totals['financing']),
            ],
            'opening' => Money::round($opening),
            'net' => $net,
            'closing' => Money::round($opening + $net),
        ];
    }

    private function classify(string $sourceType, int $entryId = 0, int $tenantId = 0): string
    {
        $investing = ['depreciation', 'fixed_asset', 'asset', 'asset_purchase', 'asset_disposal'];
        $financing = ['capital', 'loan', 'dividend', 'equity', 'share_capital', 'opening'];

        if (in_array($sourceType, $investing, true)) {
            return 'investing';
        }
        if (in_array($sourceType, $financing, true)) {
            return 'financing';
        }

        if ($entryId > 0 && in_array($sourceType, ['manual', 'manual_journal', ''], true)) {
            $hitsEquity = DB::table('journal_entry_lines as l')
                ->join('accounts as a', 'a.id', '=', 'l.account_id')
                ->where('l.journal_entry_id', $entryId)
                ->where('a.type', 'equity')
                ->exists();
            if ($hitsEquity) {
                return 'financing';
            }
        }

        return 'operating';
    }

    /** @return array<int,int> */
    private function cashAccountIds(int $tenantId): array
    {
        $codes = [];
        foreach (self::CASH_ROLES as $role) {
            try {
                $codes[] = (string) AccountResolver::account($tenantId, $role)->code;
            } catch (\Throwable $e) {
                // An installation that never mapped a role simply has no such cash account.
            }
        }
        if ($codes === []) {
            return [];
        }

        return DB::table('accounts')
            ->where('tenant_id', $tenantId)
            ->whereIn('code', array_unique($codes))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** @return array{code:string,name:string,amount:float} */
    private function line(object $movement, float $amount): array
    {
        return [
            'code' => (string) $movement->code,
            'name' => (string) $movement->name,
            'amount' => Money::round($amount),
        ];
    }
}
