<?php

namespace App\Services\Reporting;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * §16-01 — the executive dashboard's figures.
 *
 * Every number is derived here so the screen cannot invent one: profit comes
 * from the ledger (with a documented fallback to invoice totals before the
 * first posting), inventory from quantity × cost, and the project card from the
 * contracts table. The shape returned is the contract the Blade view reads.
 */
class DashboardMetricsService
{
    /** @return array<string,mixed> */
    public static function forTenant(int $tenantId): array
    {
        $hasReversed = Schema::hasColumn('invoices', 'reversed_at');
        $amountCol = Schema::hasColumn('invoices', 'subtotal') ? 'subtotal' : 'grand_total';

        $grossSales = (float) DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('type', 'sale')
            ->when($hasReversed, fn ($q) => $q->whereNull('reversed_at'))
            ->sum($amountCol);
        $salesReturns = (float) DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('type', 'return_sale')
            ->when($hasReversed, fn ($q) => $q->whereNull('reversed_at'))
            ->sum($amountCol);
        $totalSales = round($grossSales - $salesReturns, 3);

        $grossPurchases = (float) DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('type', 'purchase')
            ->when($hasReversed, fn ($q) => $q->whereNull('reversed_at'))
            ->sum($amountCol);
        $purchaseReturns = (float) DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('type', 'return_purchase')
            ->when($hasReversed, fn ($q) => $q->whereNull('reversed_at'))
            ->sum($amountCol);
        $totalPurchases = round($grossPurchases - $purchaseReturns, 3);
        $cash = (float) DB::table('accounts')->where('tenant_id', $tenantId)->whereIn('code', ['101', '102'])->sum('balance');
        $receivables = (float) DB::table('contacts')->where('tenant_id', $tenantId)->whereIn('type', ['customer', 'both'])->sum('balance');
        $payables = (float) DB::table('contacts')->where('tenant_id', $tenantId)->whereIn('type', ['supplier', 'both'])->sum('balance');
        $lowStock = (int) DB::table('products')->where('tenant_id', $tenantId)->whereColumn('quantity', '<=', 'min_quantity')->count();

        // Cost of sales comes from the ledger, like revenue: a stored balance that
        // no entry produced would make gross profit disagree with the statements.
        $cogs = (float) DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('e.tenant_id', $tenantId)
            ->where('a.type', 'expense')
            ->where('a.code', 'like', '501%')
            ->selectRaw('COALESCE(SUM(l.debit),0) - COALESCE(SUM(l.credit),0) as net')
            ->value('net');

        $ledger = DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('e.tenant_id', $tenantId)
            ->whereIn('a.type', ['revenue', 'expense'])
            ->select('a.type', DB::raw('SUM(l.credit) as credit'), DB::raw('SUM(l.debit) as debit'))
            ->groupBy('a.type')
            ->get()
            ->keyBy('type');

        $ledgerRevenue = (float) ($ledger['revenue']->credit ?? 0) - (float) ($ledger['revenue']->debit ?? 0);
        $ledgerExpense = (float) ($ledger['expense']->debit ?? 0) - (float) ($ledger['expense']->credit ?? 0);

        $revenue = $ledgerRevenue != 0.0 ? $ledgerRevenue : $totalSales;

        $inventoryValue = (float) DB::table('products')->where('tenant_id', $tenantId)
            ->sum(DB::raw('quantity * cost_price'));

        $monthLabels = [1 => t('كانون الثاني'), t('شباط'), t('آذار'), t('نيسان'), t('أيار'), t('حزيران'), t('تموز'), t('آب'), t('أيلول'), t('تشرين الأول'), t('تشرين الثاني'), t('كانون الأول')];
        $monthlySales = [];
        for ($i = 5; $i >= 0; $i--) {
            $start = now()->startOfMonth()->subMonths($i);
            $end = (clone $start)->endOfMonth();
            $mSales = (float) DB::table('invoices')
                ->where('tenant_id', $tenantId)
                ->where('type', 'sale')
                ->when($hasReversed, fn ($q) => $q->whereNull('reversed_at'))
                ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
                ->sum($amountCol);
            $mReturns = (float) DB::table('invoices')
                ->where('tenant_id', $tenantId)
                ->where('type', 'return_sale')
                ->when($hasReversed, fn ($q) => $q->whereNull('reversed_at'))
                ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
                ->sum($amountCol);
            $monthlySales[] = [
                'label' => $monthLabels[(int) $start->format('n')],
                'short' => $start->format('M'),
                'value' => round($mSales - $mReturns, 3),
            ];
        }

        return [
            'total_sales' => $totalSales,
            'total_purchases' => $totalPurchases,
            'cash' => $cash,
            'receivables' => $receivables,
            'payables' => $payables,
            'low_stock' => $lowStock,
            'cogs' => $cogs,
            'revenue' => $revenue,
            'expense' => $ledgerExpense,
            'gross_profit' => $revenue - $cogs,
            'net_profit' => $revenue - $ledgerExpense,
            'inventory_value' => $inventoryValue,
            'monthly_sales' => $monthlySales,
            'monthly_peak' => max(1.0, ...array_map(fn ($v) => max(0.0, (float) $v), array_column($monthlySales, 'value'))),
            'project' => self::projectCard($tenantId),
        ];
    }

    /** @return array<string,mixed>|null */
    public static function projectCard(int $tenantId): ?array
    {
        if (!Schema::hasTable('projects')) {
            return null;
        }

        $query = DB::table('projects as p');
        if (Schema::hasColumn('projects', 'tenant_id')) {
            $query->where('p.tenant_id', $tenantId);
        } else {
            // Legacy schema has no tenant column: scope through the customer.
            $query->join('contacts as c', 'c.id', '=', 'p.customer_id')->where('c.tenant_id', $tenantId);
        }

        $row = $query->orderByDesc('p.contract_value')
            ->first(['p.name', 'p.code', 'p.contract_value', 'p.expected_cost', 'p.actual_cost', 'p.cash_collected', 'p.completion_percentage']);

        if (!$row) {
            return null;
        }

        $contract = (float) $row->contract_value;
        $expected = (float) $row->expected_cost;
        $gross = $contract - $expected;

        return [
            'name' => $row->name,
            'code' => $row->code,
            'contract_value' => $contract,
            'expected_cost' => $expected,
            'gross_profit' => $gross,
            'margin' => $contract > 0 ? round($gross / $contract * 100, 1) : 0.0,
            'completion' => min(100, max(0, (int) $row->completion_percentage)),
            'budget_consumed' => $expected > 0 ? min(100, round((float) $row->actual_cost / $expected * 100, 1)) : 0.0,
            'cash_collected' => $contract > 0 ? min(100, round((float) $row->cash_collected / $contract * 100, 1)) : 0.0,
        ];
    }
}
