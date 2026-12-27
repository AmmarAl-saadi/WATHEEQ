<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenant;
use App\Services\Accounting\AgingAndCreditService;
use App\Services\Accounting\FinancialStatementService;
use App\Services\Accounting\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ReportsController extends Controller
{
    use ResolvesTenant;

    protected function getTenant(): ?object
    {
        $sessionTenantId = session('active_tenant_id');
        if ($sessionTenantId) {
            $t = DB::table('tenants')->where('id', $sessionTenantId)->first();
            if ($t) {
                return $t;
            }
        }
        $activeUserId = session('active_user_id');
        if ($activeUserId && Schema::hasTable('users') && Schema::hasColumn('users', 'tenant_id')) {
            $userTenantId = DB::table('users')->where('id', $activeUserId)->value('tenant_id');
            if ($userTenantId) {
                $t = DB::table('tenants')->where('id', $userTenantId)->first();
                if ($t) {
                    return $t;
                }
            }
        }
        if ($activeUserId) {
            abort(403, 'Tenant context missing.');
        }

        return null;
    }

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
        $tenantId = (int) ($tenant ? $tenant->id : 1);
        $type = $request->get('type', 'customer') === 'supplier' ? 'supplier' : 'customer';

        $result = AgingAndCreditService::buildContactAging($tenantId, $type);
        $agingData = $result['agingData'];
        $grandTotals = $result['grandTotals'];

        return view('erp.reports.aging', compact('tenant', 'type', 'agingData', 'grandTotals'));
    }

    public function customerStatement(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant ? $tenant->id : 1);
        $contacts = DB::table('contacts')->where('tenant_id', $tenantId)->orderBy('id')->get();

        $contactId = $request->query('contact_id');
        $from = (string) ($request->query('from') ?: date('Y-01-01'));
        $to = (string) ($request->query('to') ?: date('Y-m-d'));
        $hasSubmitted = $request->hasAny(['contact_id', 'from', 'to']);
        $includeOpening = $hasSubmitted ? $request->boolean('include_opening') : true;
        $showInvoices = $hasSubmitted ? $request->boolean('show_invoices') : true;
        $showVouchers = $hasSubmitted ? $request->boolean('show_vouchers') : true;

        $selectedContact = !empty($contactId)
            ? DB::table('contacts')->where('tenant_id', $tenantId)->where('id', (int) $contactId)->first()
            : null;

        $statement = $selectedContact
            ? AgingAndCreditService::statementForContact($tenantId, $selectedContact, [
                'from' => $from,
                'to' => $to,
                'include_opening' => $includeOpening,
                'show_invoices' => $showInvoices,
                'show_vouchers' => $showVouchers,
            ])
            : [
                'rows' => [],
                'opening_balance' => 0.0,
                'total_debit' => 0.0,
                'total_credit' => 0.0,
                'closing_balance' => 0.0,
                'is_supplier' => false,
            ];

        return view('erp.reports.customer_statement', compact(
            'tenant', 'contacts', 'selectedContact', 'statement',
            'from', 'to', 'includeOpening', 'showInvoices', 'showVouchers'
        ));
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

    public function cheques(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant ? $tenant->id : 1);
        $currency = $tenant->currency ?? 'JOD';

        $filterType = (string) $request->query('type', 'all');
        $filterStatus = (string) $request->query('status', 'all');
        $filterFrom = trim((string) $request->query('from', ''));
        $filterTo = trim((string) $request->query('to', ''));
        $filterQ = trim((string) $request->query('q', ''));
        $includeTotal = $request->hasAny(['type', 'status', 'from', 'to', 'q']) ? $request->boolean('include_total') : true;

        $records = collect();
        $seenNos = [];

        if (Schema::hasTable('cheques')) {
            $rows = DB::table('cheques')->where('tenant_id', $tenantId)->orderByDesc('due_date')->get();
            foreach ($rows as $c) {
                $seenNos[(string) $c->cheque_no] = true;
                $party = ($c->type ?? 'received') === 'received'
                    ? ($c->drawer_name ?: ($c->beneficiary ?: '—'))
                    : ($c->beneficiary ?: ($c->drawer_name ?: '—'));
                $records->push((object) [
                    'cheque_no' => (string) $c->cheque_no,
                    'due_date' => (string) $c->due_date,
                    'bank_name' => (string) $c->bank_name,
                    'party' => (string) $party,
                    'type' => (string) ($c->type ?? 'received'),
                    'amount' => Money::round((float) $c->amount),
                    'currency' => $currency,
                    'status' => (string) ($c->status ?? 'under_collection'),
                    'notes' => (string) ($c->notes ?: ($c->branch ?: '—')),
                ]);
            }
        }

        if (Schema::hasTable('voucher_cheques') && Schema::hasTable('vouchers')) {
            $vRows = DB::table('voucher_cheques as vc')
                ->join('vouchers as v', 'v.id', '=', 'vc.voucher_id')
                ->where('v.tenant_id', $tenantId)
                ->whereNull('v.reversed_at')
                ->select(
                    'vc.cheque_no',
                    'vc.due_date',
                    'vc.bank_name',
                    'vc.amount',
                    'vc.currency',
                    'vc.status',
                    'vc.statement',
                    'v.type as voucher_type',
                    'v.contact_name',
                    'v.voucher_no',
                    'v.statement as voucher_statement'
                )
                ->orderByDesc('vc.due_date')
                ->get();

            foreach ($vRows as $vc) {
                if (isset($seenNos[(string) $vc->cheque_no])) {
                    continue;
                }
                $records->push((object) [
                    'cheque_no' => (string) $vc->cheque_no,
                    'due_date' => (string) $vc->due_date,
                    'bank_name' => (string) $vc->bank_name,
                    'party' => (string) ($vc->contact_name ?: '—'),
                    'type' => ($vc->voucher_type ?? 'receipt') === 'payment' ? 'issued' : 'received',
                    'amount' => Money::round((float) $vc->amount),
                    'currency' => (string) ($vc->currency ?: $currency),
                    'status' => (string) ($vc->status ?: 'under_collection'),
                    'notes' => (string) ($vc->statement ?: ($vc->voucher_statement ?: $vc->voucher_no)),
                ]);
            }
        }

        $cheques = $records->filter(function ($chk) use ($filterType, $filterStatus, $filterFrom, $filterTo, $filterQ) {
            if ($filterType !== '' && $filterType !== 'all') {
                $normType = match ($filterType) {
                    'inbound' => 'received',
                    'outbound' => 'issued',
                    default => $filterType,
                };
                if ($chk->type !== $normType) {
                    return false;
                }
            }

            if ($filterStatus !== '' && $filterStatus !== 'all') {
                if ($filterStatus === 'portfolio') {
                    if (!in_array($chk->status, ['under_collection', 'deposited', 'pending', 'received'], true)) {
                        return false;
                    }
                } elseif ($chk->status !== $filterStatus) {
                    return false;
                }
            }

            if ($filterFrom !== '' && $chk->due_date !== '' && $chk->due_date < $filterFrom) {
                return false;
            }
            if ($filterTo !== '' && $chk->due_date !== '' && $chk->due_date > $filterTo) {
                return false;
            }

            if ($filterQ !== '') {
                $needle = mb_strtolower($filterQ);
                $hay = mb_strtolower($chk->bank_name . ' ' . $chk->cheque_no . ' ' . $chk->party . ' ' . $chk->notes);
                if (!str_contains($hay, $needle)) {
                    return false;
                }
            }

            return true;
        })->sortByDesc('due_date')->values();

        $totalAmount = Money::round((float) $cheques->sum('amount'));

        return view('erp.reports.cheques_report', compact(
            'tenant', 'cheques', 'totalAmount',
            'filterType', 'filterStatus', 'filterFrom', 'filterTo', 'filterQ', 'includeTotal'
        ));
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

        $typeLabels = [
            'asset' => t('أصول'),
            'liability' => t('التزامات'),
            'equity' => t('حقوق ملكية'),
            'revenue' => t('إيرادات'),
            'expense' => t('مصروفات'),
        ];

        $sanitizeCsv = static function ($val): string {
            $s = (string) $val;
            if ($s !== '' && !preg_match('/^-?\d+(?:\.\d+)?$/', $s) && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                return "'" . $s;
            }
            return $s;
        };

        $callback = function () use ($rows, $typeLabels, $sanitizeCsv) {
            $file = fopen('php://output', 'w');
            fputs($file, "\xEF\xBB\xBF");
            fputcsv($file, [t('كود الحساب'), t('اسم الحساب'), t('التبويب'), t('مدين'), t('دائن'), t('الرصيد الصافي')]);
            foreach ($rows as $a) {
                $debit = Money::round((float) $a->debit);
                $credit = Money::round((float) $a->credit);
                $net = Money::round($debit - $credit);
                fputcsv($file, [
                    $sanitizeCsv($a->code),
                    $sanitizeCsv($a->name),
                    $sanitizeCsv($typeLabels[(string) $a->type] ?? (string) $a->type),
                    number_format($debit, 3, '.', ''),
                    number_format($credit, 3, '.', ''),
                    number_format($net, 3, '.', ''),
                ]);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}
