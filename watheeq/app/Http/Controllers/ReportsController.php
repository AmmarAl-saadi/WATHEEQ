<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportsController extends Controller
{
    use ResolvesTenant;

    public function index()
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $accounts = DB::table('accounts')
            ->where('tenant_id', $tenantId)
            ->orderBy('code', 'asc')
            ->get();

        $totalSales = DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('type', 'sale')
            ->sum('grand_total');

        $totalAssets = DB::table('accounts')
            ->where('tenant_id', $tenantId)
            ->where('type', 'asset')
            ->sum('balance');

        $totalLiabilities = DB::table('accounts')
            ->where('tenant_id', $tenantId)
            ->where('type', 'liability')
            ->sum('balance');

        $totalEquity = DB::table('accounts')
            ->where('tenant_id', $tenantId)
            ->where('type', 'equity')
            ->sum('balance');

        $totalExpenses = DB::table('accounts')
            ->where('tenant_id', $tenantId)
            ->where('type', 'expense')
            ->sum('balance');

        return view('erp.reports', compact(
            'tenant', 'accounts', 'totalSales', 'totalAssets', 'totalLiabilities', 'totalEquity', 'totalExpenses'
        ));
    }

    public function accountStatement(Request $request, $id)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $account = DB::table('accounts')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->first();

        if (!$account) {
            return redirect()->route('erp.reports')->with('error', t('الحساب المالي غير موجود أو لا ينتمي لهذه المنشأة'));
        }

        $startDate = $request->get('start_date', date('Y-01-01'));
        $endDate = $request->get('end_date', date('Y-m-d'));

        $lines = DB::table('journal_entry_lines')
            ->join('journal_entries', 'journal_entry_lines.journal_entry_id', '=', 'journal_entries.id')
            ->where('journal_entries.tenant_id', $tenantId)
            ->where('journal_entry_lines.account_id', $id)
            ->whereBetween('journal_entries.date', [$startDate, $endDate])
            ->select(
                'journal_entries.id as entry_id',
                'journal_entries.entry_no',
                'journal_entries.date',
                'journal_entries.narration as entry_narration',
                'journal_entry_lines.debit',
                'journal_entry_lines.credit',
                'journal_entry_lines.description as line_description'
            )
            ->orderBy('journal_entries.date', 'asc')
            ->orderBy('journal_entries.id', 'asc')
            ->get();

        $totalDebits = $lines->sum('debit');
        $totalCredits = $lines->sum('credit');

        return view('erp.reports.account_statement', compact(
            'tenant', 'account', 'lines', 'totalDebits', 'totalCredits', 'startDate', 'endDate'
        ));
    }

    public function aging(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;
        $type = $request->get('type', 'customer');

        $contacts = DB::table('contacts')
            ->where('tenant_id', $tenantId)
            ->where(function ($q) use ($type) {
                if ($type === 'customer') {
                    $q->whereIn('type', ['customer', 'both']);
                } else {
                    $q->whereIn('type', ['supplier', 'both']);
                }
            })
            ->get();

        $today = new \DateTime();
        $agingData = [];
        $grandTotals = [
            'current' => 0,
            'days_30' => 0,
            'days_60' => 0,
            'days_90' => 0,
            'days_120_plus' => 0,
            'total' => 0
        ];

        foreach ($contacts as $c) {
            $invQuery = DB::table('invoices')
                ->where('tenant_id', $tenantId)
                ->where('contact_id', $c->id)
                ->where('status', '!=', 'paid');

            if ($type === 'customer') {
                $invQuery->where('type', 'sale');
            } else {
                $invQuery->where('type', 'purchase');
            }

            $unpaidInvoices = $invQuery->get();

            $current = 0;
            $days30 = 0;
            $days60 = 0;
            $days90 = 0;
            $days120 = 0;

            foreach ($unpaidInvoices as $inv) {
                $invDate = new \DateTime($inv->date);
                $diffDays = $today->diff($invDate)->days;
                $amount = (float) $inv->grand_total;

                if ($diffDays <= 30) {
                    $current += $amount;
                } elseif ($diffDays <= 60) {
                    $days30 += $amount;
                } elseif ($diffDays <= 90) {
                    $days60 += $amount;
                } elseif ($diffDays <= 120) {
                    $days90 += $amount;
                } else {
                    $days120 += $amount;
                }
            }

            $contactTotal = $current + $days30 + $days60 + $days90 + $days120;
            if ($contactTotal == 0 && (float) $c->balance > 0) {
                $current = (float) $c->balance;
                $contactTotal = $current;
            }

            if ($contactTotal > 0) {
                $agingData[] = [
                    'contact' => $c,
                    'current' => $current,
                    'days_30' => $days30,
                    'days_60' => $days60,
                    'days_90' => $days90,
                    'days_120_plus' => $days120,
                    'total' => $contactTotal
                ];

                $grandTotals['current'] += $current;
                $grandTotals['days_30'] += $days30;
                $grandTotals['days_60'] += $days60;
                $grandTotals['days_90'] += $days90;
                $grandTotals['days_120_plus'] += $days120;
                $grandTotals['total'] += $contactTotal;
            }
        }

        return view('erp.reports.aging', compact('tenant', 'type', 'agingData', 'grandTotals'));
    }

    public function customerStatement()
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;
        $contacts = DB::table('contacts')->where('tenant_id', $tenantId)->get();
        return view('erp.reports.customer_statement', compact('tenant', 'contacts'));
    }

    public function stockLedger()
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;
        $products = DB::table('products')->where('tenant_id', $tenantId)->get();
        return view('erp.reports.stock_ledger', compact('tenant', 'products'));
    }

    public function cheques()
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;
        $cheques = DB::table('voucher_cheques')->where('tenant_id', $tenantId)->get();
        return view('erp.reports.cheques_report', compact('tenant', 'cheques'));
    }

    public function exportExcel()
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;
        $accounts = DB::table('accounts')->where('tenant_id', $tenantId)->orderBy('code', 'asc')->get();

        $headers = [
            'Content-type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename=Trial_Balance_' . date('Ymd') . '.csv',
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0'
        ];

        $callback = function () use ($accounts) {
            $file = fopen('php://output', 'w');
            fputs($file, "\xEF\xBB\xBF");
            fputcsv($file, [t('كود الحساب'), t('اسم الحساب'), t('التبويب'), t('طبيعة الحساب'), t('الرصيد القائم')]);
            foreach ($accounts as $a) {
                fputcsv($file, [$a->code, $a->name, $a->type, in_array($a->type, ['asset', 'expense']) ? t('مدين') : t('دائن'), $a->balance]);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}
