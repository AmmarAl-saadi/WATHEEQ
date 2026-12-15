<?php

namespace App\Services\Accounting;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * §03-05 / §03-03: the periodic tax declaration.
 *
 * Preferred source is the frozen snapshot written at posting time (tax that was
 * actually applied). Installations that predate snapshots fall back to the invoice
 * rows, so the declaration is never empty and never silently zero.
 *
 * Every figure is scoped by tenant and by the DOCUMENT date (not created_at).
 */
class TaxDeclarationService
{
    /** @return array<string,mixed> */
    public function build(int $tenantId, string $from, string $to): array
    {
        $output = $this->side($tenantId, 'invoice_sale', 'sale', $from, $to);
        $input = $this->side($tenantId, 'invoice_purchase', 'purchase', $from, $to);
        $withholding = $this->salaryWithholding($tenantId, $from, $to);

        $netVat = Money::round($output['tax'] - $input['tax']);

        return [
            'from' => $from,
            'to' => $to,
            'sales' => $output,
            'purchases' => $input,
            'output_tax' => $output['tax'],
            'input_tax' => $input['tax'],
            'net_vat' => $netVat,
            'salary_withholding' => $withholding,
            'total_due' => Money::round($netVat + $withholding),
            'refundable' => $netVat < 0 ? Money::round(abs($netVat)) : 0.0,
        ];
    }

    /**
     * One side of the declaration (sales or purchases).
     *
     * @return array{source:string,documents:int,taxable_base:float,exempt_base:float,tax:float,gross:float,by_rate:array<string,array{base:float,tax:float}>}
     */
    private function side(int $tenantId, string $snapshotType, string $invoiceType, string $from, string $to): array
    {
        $snapshot = $this->fromSnapshots($tenantId, $snapshotType, $invoiceType, $from, $to);
        if ($snapshot !== null) {
            return $snapshot;
        }

        return $this->fromInvoices($tenantId, $invoiceType, $from, $to);
    }

    /** @return array<string,mixed>|null */
    private function fromSnapshots(int $tenantId, string $snapshotType, string $invoiceType, string $from, string $to): ?array
    {
        if (!Schema::hasTable('tax_snapshots')) {
            return null;
        }

        $hasReversed = Schema::hasColumn('invoices', 'reversed_at');
        $rows = DB::table('tax_snapshots as ts')
            ->join('invoices as i', function ($join) use ($invoiceType) {
                $join->on('i.id', '=', 'ts.document_id')->where('i.type', '=', $invoiceType);
            })
            ->where('ts.tenant_id', $tenantId)
            ->where('ts.document_type', $snapshotType)
            ->when($hasReversed, fn ($q) => $q->whereNull('i.reversed_at'))
            ->whereBetween('i.date', [$from, $to])
            ->select('ts.rate', 'ts.taxable_base', 'ts.tax_amount', 'ts.category')
            ->get();

        if ($rows->isEmpty()) {
            return null;
        }

        $taxable = 0;
        $exempt = 0;
        $tax = 0;
        $byRate = [];
        foreach ($rows as $r) {
            $base = (float) $r->taxable_base;
            $amount = (float) $r->tax_amount;
            if ((float) $r->rate > 0) {
                $taxable += $base;
            } else {
                $exempt += $base;
            }
            $tax += $amount;
            $key = rtrim(rtrim(number_format((float) $r->rate, 4, '.', ''), '0'), '.') ?: '0';
            $byRate[$key] ??= ['base' => 0.0, 'tax' => 0.0];
            $byRate[$key]['base'] = Money::round($byRate[$key]['base'] + $base);
            $byRate[$key]['tax'] = Money::round($byRate[$key]['tax'] + $amount);
        }

        return [
            'source' => 'snapshots',
            'documents' => DB::table('tax_snapshots as ts')
                ->join('invoices as i', function ($join) use ($invoiceType) {
                    $join->on('i.id', '=', 'ts.document_id')->where('i.type', '=', $invoiceType);
                })
                ->where('ts.tenant_id', $tenantId)
                ->where('ts.document_type', $snapshotType)
                ->when($hasReversed, fn ($q) => $q->whereNull('i.reversed_at'))
                ->whereBetween('i.date', [$from, $to])
                ->distinct()->count('ts.document_id'),
            'taxable_base' => Money::round($taxable),
            'exempt_base' => Money::round($exempt),
            'tax' => Money::round($tax),
            'gross' => Money::round($taxable + $exempt + $tax),
            'by_rate' => $byRate,
        ];
    }

    /** @return array<string,mixed> */
    private function fromInvoices(int $tenantId, string $invoiceType, string $from, string $to): array
    {
        $hasReversed = Schema::hasColumn('invoices', 'reversed_at');
        $rows = DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('type', $invoiceType)
            ->when($hasReversed, fn ($q) => $q->whereNull('reversed_at'))
            ->whereBetween('date', [$from, $to])
            ->get(['subtotal', 'tax_total', 'grand_total']);

        $taxable = 0;
        $exempt = 0;
        $tax = 0;
        foreach ($rows as $r) {
            if ((float) $r->tax_total > 0) {
                $taxable += (float) $r->subtotal;
            } else {
                $exempt += (float) $r->subtotal;
            }
            $tax += (float) $r->tax_total;
        }

        return [
            'source' => 'invoices',
            'documents' => $rows->count(),
            'taxable_base' => Money::round($taxable),
            'exempt_base' => Money::round($exempt),
            'tax' => Money::round($tax),
            'gross' => Money::round($rows->sum('grand_total')),
            'by_rate' => [],
        ];
    }

    /** Real withholding: income tax actually posted in payroll runs covering the window. */
    private function salaryWithholding(int $tenantId, string $from, string $to): float
    {
        if (!Schema::hasTable('payroll_runs')) {
            return 0.0;
        }

        $total = (float) DB::table('payroll_runs')
            ->where('tenant_id', $tenantId)
            ->whereBetween('month', [substr($from, 0, 7), substr($to, 0, 7)])
            ->sum('income_tax');

        return Money::round($total);
    }
}
