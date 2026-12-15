<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenant;
use App\Services\Accounting\AccountResolver;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * v11.0 All-in-One Enterprise Workplace Suite:
 *  - Pack 1: Restaurant / Café Floor & Table Map + Kitchen Tickets
 *  - Pack 2: Pharmacy / Food Batch Expiry Alerts + Physical Stocktaking Reconciliation (GL-integrated)
 *  - Pack 3: Hotel Housekeeping 1-Click Status Board
 *  - Pack 4: Cost Center P&L & Ledger Report + 1-Click Industry Profile Switcher
 */
class EnterpriseWorkplaceController extends Controller
{
    use ResolvesTenant;

    // ── PACK 1: POS Restaurant / Café Floor & Table Map ───────────────────────

    public function posTables()
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);

        $tables = DB::table('pos_tables')
            ->where('tenant_id', $tenantId)
            ->orderBy('section')
            ->orderBy('table_number')
            ->get();
        $zones = $tables->groupBy('section');

        return view('erp.pos.tables', compact('tenant', 'tables', 'zones'));
    }

    public function storePosTable(Request $request)
    {
        $validated = $request->validate([
            'zone' => 'required|string|max:80',
            'name' => 'required|string|max:60',
            'capacity' => 'required|integer|min:1|max:50',
        ]);

        $tenantId = (int) ($this->getTenant()->id ?? 1);
        DB::table('pos_tables')->insert([
            'tenant_id' => $tenantId,
            'section' => trim($validated['zone']),
            'table_number' => trim($validated['name']),
            'capacity' => (int) $validated['capacity'],
            'status' => 'available',
            'current_order_total' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('erp.pos.tables')->with('success', t('تمت إضافة الطاولة بنجاح!'));
    }

    public function updatePosTableStatus(Request $request, int $id)
    {
        $validated = $request->validate([
            'status' => 'required|in:available,occupied,reserved',
        ]);

        $tenantId = (int) ($this->getTenant()->id ?? 1);
        DB::table('pos_tables')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->update(['status' => $validated['status'], 'updated_at' => now()]);

        return redirect()->route('erp.pos.tables')->with('success', t('تم تحديث حالة الطاولة بنجاح.'));
    }

    // ── PACK 2A: Pharmacy / Food Batch & Expiry Alert Report ──────────────────

    public function expiryReport(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $days = max(7, min(365, (int) $request->query('days', 90)));
        $cutoff = now()->addDays($days)->toDateString();
        $today = now()->toDateString();

        $allProducts = DB::table('products')
            ->where('tenant_id', $tenantId)
            ->orderByRaw('CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END ASC, expiry_date ASC')
            ->orderBy('code')
            ->get();

        $expired = $allProducts->filter(fn ($p) => !empty($p->expiry_date) && $p->expiry_date < $today)->values();
        $expiringSoon = $allProducts->filter(fn ($p) => !empty($p->expiry_date) && $p->expiry_date >= $today && $p->expiry_date <= $cutoff)->values();
        $safe = $allProducts->filter(fn ($p) => !empty($p->expiry_date) && $p->expiry_date > $cutoff)->values();

        return view('erp.reports.expiry', compact('tenant', 'days', 'today', 'cutoff', 'allProducts', 'expired', 'expiringSoon', 'safe'));
    }

    public function updateProductBatch(Request $request)
    {
        $validated = $request->validate([
            'product_id' => 'required|integer',
            'batch_no' => 'nullable|string|max:60',
            'expiry_date' => 'nullable|date',
        ]);

        $tenantId = (int) ($this->getTenant()->id ?? 1);
        DB::table('products')
            ->where('tenant_id', $tenantId)
            ->where('id', (int) $validated['product_id'])
            ->update([
                'batch_no' => $validated['batch_no'] ?? null,
                'expiry_date' => $validated['expiry_date'] ?? null,
                'updated_at' => now(),
            ]);

        return redirect()->route('erp.reports.expiry')->with('success', t('تم تحديث رقم التشغيلة وتاريخ الصلاحية بنجاح.'));
    }

    // ── PACK 2B: Physical Stocktaking Reconciliation (مطابقة الجرد) ────────────

    public function stocktakeIndex()
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $products = DB::table('products')->where('tenant_id', $tenantId)->orderBy('code')->get();
        $history = Schema::hasTable('stocktakes')
            ? DB::table('stocktakes')->where('tenant_id', $tenantId)->orderByDesc('id')->limit(20)->get()
            : collect();

        return view('erp.inventory.stocktake', compact('tenant', 'products', 'history'));
    }

    public function storeStocktake(Request $request, JournalService $journals)
    {
        $validated = $request->validate([
            'date' => 'required|date',
            'warehouse' => 'required|string|max:120',
            'counted' => 'required|array',
            'notes' => 'nullable|string|max:500',
        ]);

        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $products = DB::table('products')->where('tenant_id', $tenantId)->get()->keyBy('id');

        $totalVarQty = 0.0;
        $totalVarValue = 0.0;
        $changedItems = [];

        foreach ($validated['counted'] as $pid => $actualQtyRaw) {
            $pid = (int) $pid;
            if (!$products->has($pid) || $actualQtyRaw === '' || $actualQtyRaw === null) {
                continue;
            }
            $prod = $products->get($pid);
            $sysQty = (float) ($prod->quantity ?? 0);
            $actualQty = max(0.0, (float) $actualQtyRaw);
            $diffQty = round($actualQty - $sysQty, 3);
            if (abs($diffQty) < 0.0005) {
                continue;
            }
            $unitCost = (float) ($prod->cost_price ?? 0);
            $diffVal = Money::round($diffQty * $unitCost);
            $totalVarQty += $diffQty;
            $totalVarValue = Money::round($totalVarValue + $diffVal);
            $changedItems[] = ['product' => $prod, 'actual' => $actualQty, 'diff_qty' => $diffQty, 'diff_val' => $diffVal];
        }

        if (empty($changedItems)) {
            return redirect()->route('erp.inventory.stocktake')->with('success', t('المخزون مطابق تماماً للجرد الفعلي — لا توجد فروقات للترحيل.'));
        }

        $stocktakeNo = 'STK-' . date('Ymd') . '-' . str_pad((string) (DB::table('stocktakes')->where('tenant_id', $tenantId)->count() + 1), 3, '0', STR_PAD_LEFT);
        $journalId = null;

        DB::transaction(function () use ($tenantId, $validated, $changedItems, $totalVarQty, $totalVarValue, $stocktakeNo, $journals, &$journalId): void {
            foreach ($changedItems as $ci) {
                DB::table('products')->where('id', $ci['product']->id)->update([
                    'quantity' => $ci['actual'],
                    'updated_at' => now(),
                ]);
                if (Schema::hasTable('stock_movements')) {
                    DB::table('stock_movements')->insert([
                        'tenant_id' => $tenantId,
                        'product_id' => $ci['product']->id,
                        'movement_type' => $ci['diff_qty'] > 0 ? 'stocktake_in' : 'stocktake_out',
                        'quantity' => $ci['diff_qty'],
                        'unit_cost' => (float) ($ci['product']->cost_price ?? 0),
                        'total_cost' => abs($ci['diff_val']),
                        'balance_after' => $ci['actual'],
                        'warehouse' => $validated['warehouse'],
                        'source_type' => 'stocktake',
                        'source_id' => null,
                        'movement_date' => $validated['date'],
                        'notes' => $stocktakeNo . (!empty($validated['notes']) ? ' — ' . $validated['notes'] : ''),
                        'created_at' => now(),
                    ]);
                }
            }

            if (abs($totalVarValue) >= 0.001) {
                AccountResolver::ensureDefaults($tenantId);
                $invAcc = AccountResolver::account($tenantId, 'inventory');
                $cogsAcc = AccountResolver::account($tenantId, 'cogs');

                if ($invAcc && $cogsAcc) {
                    $absVal = Money::round(abs($totalVarValue));
                    $lines = $totalVarValue > 0
                        ? [
                            ['account_id' => $invAcc->id, 'debit' => $absVal, 'credit' => 0, 'description' => t('زيادة جرد فعلي — ') . $stocktakeNo],
                            ['account_id' => $cogsAcc->id, 'debit' => 0, 'credit' => $absVal, 'description' => t('تسوية فائض جرد مخزون')],
                        ]
                        : [
                            ['account_id' => $cogsAcc->id, 'debit' => $absVal, 'credit' => 0, 'description' => t('عجز جرد فعلي — ') . $stocktakeNo],
                            ['account_id' => $invAcc->id, 'debit' => 0, 'credit' => $absVal, 'description' => t('تسوية نقص جرد مخزون')],
                        ];

                    $journalId = $journals->post(
                        $tenantId,
                        $validated['date'],
                        t('تسوية مطابقة الجرد الفعلي :no', ['no' => $stocktakeNo]),
                        $lines,
                        ['source_type' => 'stocktake']
                    );
                }
            }

            DB::table('stocktakes')->insert([
                'tenant_id' => $tenantId,
                'stocktake_no' => $stocktakeNo,
                'date' => $validated['date'],
                'warehouse' => $validated['warehouse'],
                'total_variance_qty' => round($totalVarQty, 3),
                'total_variance_value' => $totalVarValue,
                'journal_entry_id' => $journalId,
                'notes' => $validated['notes'] ?? null,
                'status' => 'posted',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return redirect()->route('erp.inventory.stocktake')->with('success', t('تم ترحيل مطابقة الجرد :no وتحديث الكميات والقيد المحاسبي بنجاح!', ['no' => $stocktakeNo]));
    }

    // ── PACK 3: Hotel Housekeeping 1-Click Room Status ────────────────────────

    public function updateHotelRoomStatus(Request $request, int $id)
    {
        $validated = $request->validate([
            'status' => 'required|in:available,occupied,cleaning,maintenance',
        ]);

        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $update = ['status' => $validated['status'], 'updated_at' => now()];
        if ($validated['status'] === 'available') {
            $update['current_guest'] = null;
        }

        DB::table('hotel_rooms')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->update($update);

        return redirect()->route('erp.hotels')->with('success', t('تم تحديث حالة الغرفة الفندقية بنجاح.'));
    }

    // ── PACK 4: Cost Center P&L & Ledger Report + Industry Profile Switcher ───

    public function costCenterReport(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $from = (string) $request->query('from', date('Y-01-01'));
        $to = (string) $request->query('to', date('Y-m-d'));
        $selectedCc = $request->query('cost_center_id') ? (int) $request->query('cost_center_id') : null;

        $costCenters = DB::table('cost_centers')->where('tenant_id', $tenantId)->orderBy('code')->get();

        $summary = [];
        foreach ($costCenters as $cc) {
            $q = DB::table('journal_entry_lines as l')
                ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
                ->join('accounts as a', 'a.id', '=', 'l.account_id')
                ->where('e.tenant_id', $tenantId)
                ->whereIn('e.status', ['posted', 'reversed'])
                ->whereBetween('e.date', [$from, $to])
                ->where('l.cost_center_id', $cc->id)
                ->selectRaw("
                    COALESCE(SUM(CASE WHEN a.type = 'revenue' THEN (l.credit - l.debit) ELSE 0 END), 0) as rev,
                    COALESCE(SUM(CASE WHEN a.type = 'expense' THEN (l.debit - l.credit) ELSE 0 END), 0) as exp,
                    COALESCE(SUM(l.debit), 0) as total_debit,
                    COALESCE(SUM(l.credit), 0) as total_credit,
                    COUNT(l.id) as line_count
                ")
                ->first();

            $rev = round((float) ($q->rev ?? 0), 3);
            $exp = round((float) ($q->exp ?? 0), 3);
            $summary[] = (object) [
                'id' => $cc->id,
                'code' => $cc->code,
                'name' => $cc->name,
                'revenue' => $rev,
                'expenses' => $exp,
                'net' => round($rev - $exp, 3),
                'line_count' => (int) ($q->line_count ?? 0),
            ];
        }

        $detailLines = DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->join('cost_centers as cc', 'cc.id', '=', 'l.cost_center_id')
            ->where('e.tenant_id', $tenantId)
            ->whereIn('e.status', ['posted', 'reversed'])
            ->whereBetween('e.date', [$from, $to])
            ->when($selectedCc, fn ($q) => $q->where('l.cost_center_id', $selectedCc))
            ->select('e.entry_no', 'e.date', 'cc.code as cc_code', 'cc.name as cc_name', 'a.code as acc_code', 'a.name as acc_name', 'l.debit', 'l.credit', 'l.description')
            ->orderByDesc('e.date')
            ->orderByDesc('l.id')
            ->limit(200)
            ->get();

        return view('erp.reports.cost_centers', compact('tenant', 'from', 'to', 'costCenters', 'selectedCc', 'summary', 'detailLines'));
    }

    public function updateIndustryProfile(Request $request)
    {
        $validated = $request->validate([
            'industry_profile' => 'required|in:all,trading,restaurant,pharmacy,hotel,services',
        ]);

        $tenantId = (int) ($this->getTenant()->id ?? 1);
        if (Schema::hasColumn('tenants', 'industry_profile')) {
            DB::table('tenants')->where('id', $tenantId)->update([
                'industry_profile' => $validated['industry_profile'],
                'updated_at' => now(),
            ]);
        }

        return redirect()->route('erp.admin')->with('success', t('تم تفعيل ملف القطاع التجاري وتخصيص أدوات المنشأة بنجاح!'));
    }

    // ── v11.1 HR Leaves, Official Payslip, 6-Col Trial Balance & Audit Trail ─

    public function hrLeaves(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $employees = DB::table('employees')->where('tenant_id', $tenantId)->orderBy('name')->get();
        $leaves = Schema::hasTable('employee_leaves')
            ? DB::table('employee_leaves as l')
                ->join('employees as e', 'e.id', '=', 'l.employee_id')
                ->where('l.tenant_id', $tenantId)
                ->select('l.*', 'e.name as employee_name', 'e.emp_code', 'e.department')
                ->orderByDesc('l.id')
                ->get()
            : collect();

        $usedAnnualByEmp = $leaves->where('leave_type', 'annual')->where('status', 'approved')->groupBy('employee_id')->map->sum('days');

        return view('erp.hr.leaves', compact('tenant', 'employees', 'leaves', 'usedAnnualByEmp'));
    }

    public function storeHrLeave(Request $request)
    {
        $validated = $request->validate([
            'employee_id' => 'required|integer',
            'leave_type' => 'required|in:annual,sick,unpaid,maternity,official',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'reason' => 'nullable|string|max:500',
        ]);

        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $empExists = DB::table('employees')->where('tenant_id', $tenantId)->where('id', (int) $validated['employee_id'])->exists();
        if (!$empExists) {
            return back()->with('error', t('الموظف غير موجود.'));
        }

        $days = \Carbon\Carbon::parse($validated['start_date'])->diffInDays(\Carbon\Carbon::parse($validated['end_date'])) + 1;

        DB::table('employee_leaves')->insert([
            'tenant_id' => $tenantId,
            'employee_id' => (int) $validated['employee_id'],
            'leave_type' => $validated['leave_type'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'days' => max(1, (int) $days),
            'status' => 'pending',
            'reason' => $validated['reason'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('erp.hr.leaves')->with('success', t('تم تسجيل طلب الإجازة بنجاح (:days أيام).', ['days' => $days]));
    }

    public function updateHrLeaveStatus(Request $request, int $id)
    {
        $validated = $request->validate([
            'status' => 'required|in:approved,rejected',
        ]);

        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $actorName = DB::table('users')->where('id', (int) session('active_user_id', 1))->value('name') ?? 'HR Manager';

        DB::table('employee_leaves')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->update([
                'status' => $validated['status'],
                'approved_by' => $actorName,
                'updated_at' => now(),
            ]);

        return redirect()->route('erp.hr.leaves')->with('success', t('تم تحديث حالة طلب الإجازة بنجاح.'));
    }

    public function hrPayslip(Request $request, int $id)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $employee = DB::table('employees')->where('tenant_id', $tenantId)->where('id', $id)->first();
        if (!$employee) {
            return redirect()->route('erp.hr')->with('error', t('الموظف غير موجود.'));
        }

        $month = (string) $request->query('month', date('Y-m'));
        $settings = \App\Services\Accounting\PayrollRules::settingsFor($tenantId, $month);

        $empSscPct = is_numeric($settings['ssc_employee_rate'] ?? null) ? (float) $settings['ssc_employee_rate'] : 7.50;
        $erSscPct = is_numeric($settings['ssc_employer_rate'] ?? null) ? (float) $settings['ssc_employer_rate'] : 14.25;
        $sscCap = (float) ($settings['ssc_ceiling'] ?? 3000.000);

        $basic = (float) ($employee->basic_salary ?? $employee->salary ?? 0);
        $allowances = (float) ($employee->allowances ?? 0);
        $otherDed = (float) ($employee->deductions ?? 0);
        $gross = Money::round($basic + $allowances);
        $sscBase = $sscCap > 0 ? min($basic, $sscCap) : $basic;
        $empSsc = Money::round($sscBase * ($empSscPct / 100));
        $erSsc = Money::round($sscBase * ($erSscPct / 100));
        $netPay = Money::round($gross - $empSsc - $otherDed);
        $amountInWords = \App\Services\Platform\PrintTemplateService::amountInWords($netPay, $tenant->currency ?? 'JOD', app()->getLocale());

        return view('erp.hr.payslip', compact(
            'tenant', 'employee', 'month', 'basic', 'allowances', 'gross',
            'empSscPct', 'erSscPct', 'empSsc', 'erSsc', 'otherDed', 'netPay', 'amountInWords'
        ));
    }

    public function trialBalanceSixCol(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $from = (string) $request->query('from', date('Y-01-01'));
        $to = (string) $request->query('to', date('Y-m-d'));

        $accounts = DB::table('accounts')->where('tenant_id', $tenantId)->orderBy('code')->get();

        $openingRaw = DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('e.tenant_id', $tenantId)
            ->whereIn('e.status', ['posted', 'reversed'])
            ->where('e.date', '<', $from)
            ->groupBy('l.account_id')
            ->selectRaw('l.account_id, COALESCE(SUM(l.debit), 0) as d, COALESCE(SUM(l.credit), 0) as c')
            ->get()
            ->keyBy('account_id');

        $periodRaw = DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('e.tenant_id', $tenantId)
            ->whereIn('e.status', ['posted', 'reversed'])
            ->whereBetween('e.date', [$from, $to])
            ->groupBy('l.account_id')
            ->selectRaw('l.account_id, COALESCE(SUM(l.debit), 0) as d, COALESCE(SUM(l.credit), 0) as c')
            ->get()
            ->keyBy('account_id');

        $rows = [];
        $totals = ['op_d' => 0.0, 'op_c' => 0.0, 'mv_d' => 0.0, 'mv_c' => 0.0, 'cl_d' => 0.0, 'cl_c' => 0.0];

        foreach ($accounts as $acc) {
            $opNet = (float) ($openingRaw->get($acc->id)->d ?? 0) - (float) ($openingRaw->get($acc->id)->c ?? 0);
            $opD = $opNet > 0 ? round($opNet, 3) : 0.0;
            $opC = $opNet < 0 ? round(abs($opNet), 3) : 0.0;

            $mvD = round((float) ($periodRaw->get($acc->id)->d ?? 0), 3);
            $mvC = round((float) ($periodRaw->get($acc->id)->c ?? 0), 3);

            $clNet = ($opD - $opC) + ($mvD - $mvC);
            $clD = $clNet > 0 ? round($clNet, 3) : 0.0;
            $clC = $clNet < 0 ? round(abs($clNet), 3) : 0.0;

            if ($opD == 0 && $opC == 0 && $mvD == 0 && $mvC == 0) {
                continue;
            }

            $totals['op_d'] += $opD;
            $totals['op_c'] += $opC;
            $totals['mv_d'] += $mvD;
            $totals['mv_c'] += $mvC;
            $totals['cl_d'] += $clD;
            $totals['cl_c'] += $clC;

            $rows[] = (object) [
                'id' => $acc->id,
                'code' => $acc->code,
                'name' => $acc->name,
                'type' => $acc->type,
                'op_d' => $opD, 'op_c' => $opC,
                'mv_d' => $mvD, 'mv_c' => $mvC,
                'cl_d' => $clD, 'cl_c' => $clC,
            ];
        }

        $balanced = abs($totals['cl_d'] - $totals['cl_c']) < 0.001 && abs($totals['mv_d'] - $totals['mv_c']) < 0.001;

        return view('erp.reports.trial_balance_6col', compact('tenant', 'from', 'to', 'rows', 'totals', 'balanced'));
    }

    public function auditLogReport(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $q = trim((string) $request->query('q', ''));
        $action = trim((string) $request->query('action', ''));

        $logs = Schema::hasTable('audit_logs')
            ? DB::table('audit_logs')
                ->where('tenant_id', $tenantId)
                ->when($action !== '', fn ($qb) => $qb->where('action', $action))
                ->when($q !== '', fn ($qb) => $qb->where(function ($w) use ($q) {
                    $w->where('user_name', 'like', "%{$q}%")
                        ->orWhere('action', 'like', "%{$q}%")
                        ->orWhere('auditable_type', 'like', "%{$q}%")
                        ->orWhere('after_json', 'like', "%{$q}%")
                        ->orWhere('reason', 'like', "%{$q}%");
                }))
                ->orderByDesc('id')
                ->limit(150)
                ->get()
            : collect();

        $actions = Schema::hasTable('audit_logs')
            ? DB::table('audit_logs')->where('tenant_id', $tenantId)->distinct()->pluck('action')->sort()->values()
            : collect();

        return view('erp.reports.audit_log', compact('tenant', 'logs', 'actions', 'q', 'action'));
    }
}
