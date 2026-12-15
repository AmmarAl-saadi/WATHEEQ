<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenant;
use App\Services\Accounting\FinancialStatementService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportsController extends Controller
{
    use ResolvesTenant;

    /**
     * §02-05 — the financial statements screen reads posted journal lines only.
     * The stored `accounts.balance` column is a cache: when it disagrees with the
     * ledger the page says so instead of printing a figure nobody can audit.
     */
    public function index(FinancialStatementService $statements)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $from = date('Y-01-01');
        $to = date('Y-m-d');

        $movements = $statements->movements($tenantId, $from, $to);

        // Trial balance: one row per account that moved, with its natural side.
        $trialBalance = collect($movements)->map(function ($m) {
            $net = (float) $m->debit - (float) $m->credit;

            return (object) [
                'id' => (int) $m->account_id,
                'code' => (string) $m->code,
                'name' => (string) $m->name,
                'type' => (string) $m->type,
                'debit' => (float) $m->debit,
                'credit' => (float) $m->credit,
                'net' => $net,
            ];
        })->values();

        $sumDebit = (float) $trialBalance->sum('debit');
        $sumCredit = (float) $trialBalance->sum('credit');
        $balanced = abs($sumDebit - $sumCredit) < 0.0005;

        $income = $statements->incomeStatement($tenantId, $from, $to);
        $balance = $statements->balanceSheet($tenantId, $to);

        // Reconciliation: the cache column (natural sign per account type) versus the ledger it should mirror.
        $cached = (float) DB::table('accounts')
            ->where('tenant_id', $tenantId)
            ->whereIn('type', ['asset', 'liability', 'equity'])
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'asset' THEN balance ELSE -balance END), 0) as pos")
            ->value('pos');
        $ledgerPosition = 0.0;
        foreach ($movements as $m) {
            if (in_array($m->type, ['asset', 'liability', 'equity'], true)) {
                $ledgerPosition += (float) $m->debit - (float) $m->credit;
            }
        }
        $cacheDrift = round($cached - $ledgerPosition, 3);

        $netProfit = (float) $income['totals']['net'];

        // Only report pages that exist in this build are offered as shortcuts.
        $shortcuts = [
            ['title' => t('كشف حساب عميل تحليلي'), 'desc' => t('حركات فواتير وسندات العميل بالتفصيل'), 'url' => route('erp.reports.customer_statement')],
            ['title' => t('كشف أعمار الديون (Aging Report)'), 'desc' => t('تحليل مديونية العملاء حسب فترات التأخير'), 'url' => route('erp.reports.aging', ['type' => 'customer'])],
            ['title' => t('كشف أعمار ديون الموردين'), 'desc' => t('تحليل مستحقات الموردين حسب فترات التأخير'), 'url' => route('erp.reports.aging', ['type' => 'supplier'])],
            ['title' => t('قائمة الدخل (Income Statement)'), 'desc' => t('الإيرادات والمصروفات من القيود المرحّلة'), 'url' => route('erp.reports.income_statement')],
            ['title' => t('الميزانية العمومية (قائمة المركز المالي)'), 'desc' => t('الأصول والالتزامات وحقوق الملكية'), 'url' => route('erp.reports.balance_sheet')],
            ['title' => t('قائمة التدفقات النقدية (Cash Flow Statement)'), 'desc' => t('التدفقات التشغيلية والاستثمارية والتمويلية'), 'url' => route('erp.reports.cash_flow')],
            ['title' => t('كشف حركة الأصناف والمستودعات'), 'desc' => t('حركة الوارد والمنصرف والرصيد اللحظي'), 'url' => route('erp.reports.stock_ledger')],
            ['title' => t('حافظة الشيكات الصادرة'), 'desc' => t('شيكات الموردين وتواريخ استحقاقها'), 'url' => route('erp.reports.cheques')],
            ['title' => t('تقرير أرباح المبيعات وهوامش الربح'), 'desc' => t('مقارنة صافي المبيعات بتكلفة البضاعة والربح لكل فاتورة'), 'url' => route('erp.reports.sales_profit')],
            ['title' => t('تقرير مراكز التكلفة والأرباح'), 'desc' => t('تحليل الإيرادات والمصروفات حسب الفروع والمشاريع والأقسام'), 'url' => route('erp.reports.cost_centers')],
            ['title' => t('تقارير الصلاحية والتشغيلات (Batch & Expiry)'), 'desc' => t('مراقبة الأصناف المنتهية أو المقاربة للانتهاء'), 'url' => route('erp.reports.expiry')],
            ['title' => t('ميزان المراجعة الشامل (6 أعمدة)'), 'desc' => t('افتتاحي + حركات الفترة + ختامي وفق معايير التدقيق'), 'url' => route('erp.reports.trial_balance_6col')],
            ['title' => t('سجل التدقيق وأرشيف الحركات (Audit Trail)'), 'desc' => t('سجل موثق بسلسلة SHA-256 لكل حركة ومستخدم'), 'url' => route('erp.reports.audit_log')],
        ];

        return view('erp.reports', [
            'shortcuts' => $shortcuts,
            'tenant' => $tenant,
            'trialBalance' => $trialBalance,
            'sumDebit' => round($sumDebit, 3),
            'sumCredit' => round($sumCredit, 3),
            'balanced' => $balanced,
            'income' => $income,
            'balanceSheet' => $balance,
            'netProfit' => $netProfit,
            'totalAssets' => (float) $balance['totals']['assets'],
            'totalLiabilities' => (float) $balance['totals']['liabilities'],
            'cacheDrift' => $cacheDrift,
            'periodFrom' => $from,
            'periodTo' => $to,
        ]);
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

    public function stockLedger(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant ? $tenant->id : 1);
        $products = DB::table('products')->where('tenant_id', $tenantId)->orderBy('code')->get();
        $warehouses = DB::table('products')->where('tenant_id', $tenantId)->whereNotNull('warehouse')->distinct()->pluck('warehouse');

        $productId = $request->query('product_id');
        $warehouse = $request->query('warehouse', 'all');
        $moveType = $request->query('movement_type', 'all');
        $from = (string) $request->query('from', date('Y-01-01'));
        $to = (string) $request->query('to', date('Y-m-d'));

        $movements = collect();
        if (\Illuminate\Support\Facades\Schema::hasTable('stock_movements')) {
            $q = DB::table('stock_movements as sm')
                ->leftJoin('products as p', 'p.id', '=', 'sm.product_id')
                ->where('sm.tenant_id', $tenantId)
                ->whereDate('sm.movement_date', '>=', $from)
                ->whereDate('sm.movement_date', '<=', $to)
                ->select(
                    'sm.*',
                    'p.code as product_code',
                    'p.name as product_name',
                    'p.unit as product_unit',
                    'p.batch_no',
                    'p.expiry_date'
                );

            if (!empty($productId)) {
                $q->where('sm.product_id', (int) $productId);
            }
            if ($warehouse !== '' && $warehouse !== 'all') {
                $q->where('sm.warehouse', $warehouse);
            }
            if ($moveType !== '' && $moveType !== 'all') {
                $q->where('sm.movement_type', 'like', $moveType . '%');
            }

            $movements = $q->orderByDesc('sm.movement_date')->orderByDesc('sm.id')->limit(300)->get();
        }

        $totalIn = (float) $movements->filter(fn ($m) => (float) $m->quantity > 0)->sum('quantity');
        $totalOut = (float) $movements->filter(fn ($m) => (float) $m->quantity < 0)->sum(fn ($m) => abs((float) $m->quantity));

        return view('erp.reports.stock_ledger', compact(
            'tenant', 'products', 'warehouses', 'movements', 'productId', 'warehouse', 'moveType', 'from', 'to', 'totalIn', 'totalOut'
        ));
    }

    public function cheques()
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;
        $cheques = DB::table('voucher_cheques')->where('tenant_id', $tenantId)->get();
        return view('erp.reports.cheques_report', compact('tenant', 'cheques'));
    }

    public function exportExcel(Request $request, FinancialStatementService $statements)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;
        $from = $request->get('start_date', date('Y-01-01'));
        $to = $request->get('end_date', date('Y-m-d'));

        $rows = $statements->movements($tenantId, $from, $to);

        $headers = [
            'Content-type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename=Trial_Balance_' . date('Ymd') . '.csv',
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0'
        ];

        $callback = function () use ($rows) {
            $file = fopen('php://output', 'w');
            fputs($file, "\xEF\xBB\xBF");
            fputcsv($file, [t('كود الحساب'), t('اسم الحساب'), t('التبويب'), t('مدين'), t('دائن'), t('الرصيد الصافي')]);
            foreach ($rows as $a) {
                $net = round((float) $a->debit - (float) $a->credit, 3);
                fputcsv($file, [$a->code, $a->name, $a->type, $a->debit, $a->credit, $net]);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}
