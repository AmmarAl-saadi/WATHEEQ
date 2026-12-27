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

    public function stocktakeIndex(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $selectedWarehouse = trim((string) $request->query('warehouse', ''));

        $warehouses = DB::table('products')
            ->where('tenant_id', $tenantId)
            ->whereNotNull('warehouse')
            ->where('warehouse', '!=', '')
            ->distinct()
            ->orderBy('warehouse')
            ->pluck('warehouse')
            ->values();

        $productsQuery = DB::table('products')->where('tenant_id', $tenantId);
        if ($selectedWarehouse !== '') {
            $productsQuery->where('warehouse', $selectedWarehouse);
        }
        $products = $productsQuery->orderBy('code')->get();

        $history = Schema::hasTable('stocktakes')
            ? DB::table('stocktakes')->where('tenant_id', $tenantId)->orderByDesc('id')->limit(20)->get()
            : collect();

        return view('erp.inventory.stocktake', compact('tenant', 'products', 'history', 'warehouses', 'selectedWarehouse'));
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
        $warehouseFilter = trim((string) $validated['warehouse']);
        $tenantWarehouses = DB::table('products')
            ->where('tenant_id', $tenantId)
            ->whereNotNull('warehouse')
            ->where('warehouse', '!=', '')
            ->distinct()
            ->pluck('warehouse')
            ->all();

        $productsQuery = DB::table('products')->where('tenant_id', $tenantId);
        if ($warehouseFilter !== '' && in_array($warehouseFilter, $tenantWarehouses, true)) {
            $productsQuery->where('warehouse', $warehouseFilter);
        }
        $products = $productsQuery->get()->keyBy('id');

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
        $targetStatus = (string) $validated['status'];

        $room = DB::table('hotel_rooms')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->first();

        if (!$room) {
            return redirect()->route('erp.hotels')->with('error', t('الغرفة غير موجودة في هذا الفندق.'));
        }

        // QA-063: Never allow housekeeping to flip an occupied room to cleaning/available
        // while an active unsettled checked_in booking exists (prevents stranding unpaid folio balance!).
        if (
            $room->status === 'occupied'
            && in_array($targetStatus, ['available', 'cleaning'], true)
            && Schema::hasTable('hotel_bookings')
        ) {
            $activeBookings = DB::table('hotel_bookings')
                ->where('tenant_id', $tenantId)
                ->where('room_id', $id)
                ->where('status', 'checked_in')
                ->get();

            foreach ($activeBookings as $bk) {
                $remainingFils = Money::toFils($bk->total_amount ?? 0) - Money::toFils($bk->paid_amount ?? 0);
                if ($remainingFils > 0) {
                    return redirect()
                        ->route('erp.hotels.bookings.folio', (int) $bk->id)
                        ->with('error', t('لا يمكن تغيير حالة الغرفة المشغولة قبل تسوية رصيد النزيل المتبقي (:rem) من شاشة كشف النزيل والمغادرة (Guest Folio Checkout).', [
                            'rem' => number_format(Money::fromFils($remainingFils), 3),
                        ]));
                }
            }
        }

        DB::transaction(function () use ($tenantId, $id, $targetStatus): void {
            $update = ['status' => $targetStatus, 'updated_at' => now()];
            if (in_array($targetStatus, ['available', 'cleaning'], true)) {
                $update['current_guest'] = null;
            }

            $updatedRows = DB::table('hotel_rooms')
                ->where('tenant_id', $tenantId)
                ->where('id', $id)
                ->update($update);

            if ($updatedRows > 0 && in_array($targetStatus, ['available', 'cleaning'], true) && Schema::hasTable('hotel_bookings')) {
                DB::table('hotel_bookings')
                    ->where('tenant_id', $tenantId)
                    ->where('room_id', $id)
                    ->where('status', 'checked_in')
                    ->update([
                        'status' => 'checked_out',
                        'updated_at' => now(),
                    ]);
            }
        });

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

        $hrSettings = Schema::hasTable('hr_settings')
            ? DB::table('hr_settings')->where('tenant_id', $tenantId)->first()
            : null;
        $annualLimit = (int) ($hrSettings->total_allowed_vacation_days ?? 14);
        $sickPaidLimit = (int) ($hrSettings->paid_sick_leave_days ?? 14);
        $sickHalfLimit = (int) ($hrSettings->half_paid_sick_leave_days ?? 14);

        $currentYear = date('Y');
        $usedAnnualByEmp = $leaves
            ->where('leave_type', 'annual')
            ->where('status', 'approved')
            ->filter(static fn ($lv) => str_starts_with((string) ($lv->start_date ?? ''), $currentYear . '-'))
            ->groupBy('employee_id')
            ->map->sum('days');

        return view('erp.hr.leaves', compact(
            'tenant', 'employees', 'leaves', 'usedAnnualByEmp',
            'annualLimit', 'sickPaidLimit', 'sickHalfLimit'
        ));
    }

    public function storeHrLeave(Request $request)
    {
        $validated = $request->validate([
            'employee_id' => 'required|integer',
            'leave_type' => 'required|in:annual,sick,unpaid,maternity,official',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'reason' => 'nullable|string|max:500',
        ], [
            'employee_id.required' => t('يرجى اختيار الموظف.'),
            'employee_id.integer' => t('معرّف الموظف غير صالح.'),
            'leave_type.required' => t('نوع الإجازة مطلوب.'),
            'leave_type.in' => t('نوع الإجازة المختار غير صالح.'),
            'start_date.required' => t('تاريخ بداية الإجازة مطلوب.'),
            'start_date.date' => t('تاريخ بداية الإجازة غير صالح.'),
            'end_date.required' => t('تاريخ نهاية الإجازة مطلوب.'),
            'end_date.date' => t('تاريخ نهاية الإجازة غير صالح.'),
            'end_date.after_or_equal' => t('تاريخ نهاية الإجازة يجب أن يكون مساوياً لتاريخ البداية أو بعده.'),
            'reason.max' => t('سبب الإجازة يجب ألا يتجاوز 500 حرف.'),
        ]);

        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $empId = (int) $validated['employee_id'];
        $empExists = DB::table('employees')->where('tenant_id', $tenantId)->where('id', $empId)->exists();
        if (!$empExists) {
            return back()->withInput()->with('error', t('الموظف غير موجود.'));
        }

        $startDate = (string) $validated['start_date'];
        $endDate = (string) $validated['end_date'];
        $days = max(1, (int) (\Carbon\Carbon::parse($startDate)->diffInDays(\Carbon\Carbon::parse($endDate)) + 1));

        // QA-103: Reject overlapping pending/approved leaves for the same employee
        $overlapExists = DB::table('employee_leaves')
            ->where('tenant_id', $tenantId)
            ->where('employee_id', $empId)
            ->whereIn('status', ['pending', 'approved'])
            ->where('start_date', '<=', $endDate)
            ->where('end_date', '>=', $startDate)
            ->exists();
        if ($overlapExists) {
            return back()->withInput()->with('error', t('يتعارض تاريخ الإجازة المطلوب مع إجازة أخرى قائمة أو معتمدة لنفس الموظف.'));
        }

        // QA-103: Enforce dynamic annual/sick leave balance from tenant hr_settings
        $hrSettings = Schema::hasTable('hr_settings')
            ? DB::table('hr_settings')->where('tenant_id', $tenantId)->first()
            : null;
        $leaveYear = substr($startDate, 0, 4);

        if ($validated['leave_type'] === 'annual') {
            $annualLimit = (int) ($hrSettings->total_allowed_vacation_days ?? 14);
            $usedDays = (int) DB::table('employee_leaves')
                ->where('tenant_id', $tenantId)
                ->where('employee_id', $empId)
                ->where('leave_type', 'annual')
                ->whereIn('status', ['pending', 'approved'])
                ->where('start_date', 'like', $leaveYear . '-%')
                ->sum('days');
            if ($annualLimit > 0 && ($usedDays + $days) > $annualLimit) {
                $remaining = max(0, $annualLimit - $usedDays);
                return back()->withInput()->with('error', t('الرصيد المتبقي للإجازة السنوية (:rem يوم) لا يكفي للطلب (:req أيام) من الحد المعتمد (:limit يوم).', [
                    'rem' => $remaining,
                    'req' => $days,
                    'limit' => $annualLimit,
                ]));
            }
        } elseif ($validated['leave_type'] === 'sick') {
            $sickLimit = (int) ($hrSettings->paid_sick_leave_days ?? 14) + (int) ($hrSettings->half_paid_sick_leave_days ?? 14);
            $usedSick = (int) DB::table('employee_leaves')
                ->where('tenant_id', $tenantId)
                ->where('employee_id', $empId)
                ->where('leave_type', 'sick')
                ->whereIn('status', ['pending', 'approved'])
                ->where('start_date', 'like', $leaveYear . '-%')
                ->sum('days');
            if ($sickLimit > 0 && ($usedSick + $days) > $sickLimit) {
                return back()->withInput()->with('error', t('تجاوزت أيام الإجازة المرضية الحد السنوي المعتمد (:limit يوم).', [
                    'limit' => $sickLimit,
                ]));
            }
        }

        DB::table('employee_leaves')->insert([
            'tenant_id' => $tenantId,
            'employee_id' => $empId,
            'leave_type' => $validated['leave_type'],
            'start_date' => $startDate,
            'end_date' => $endDate,
            'days' => $days,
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
        $sscConfigured = \App\Services\Accounting\PayrollRules::configuredFor($tenantId, $month);

        $empSscPct = is_numeric($settings['ssc_employee_rate'] ?? null) ? (float) $settings['ssc_employee_rate'] : 0.0;
        $erSscPct = is_numeric($settings['ssc_employer_rate'] ?? null) ? (float) $settings['ssc_employer_rate'] : 0.0;
        $sscCap = (float) ($settings['ssc_ceiling'] ?? 0.0);

        $isPostedSnapshot = false;
        $postedLine = null;
        if (Schema::hasTable('payroll_runs') && Schema::hasTable('payroll_run_lines')) {
            $postedLine = DB::table('payroll_run_lines as l')
                ->join('payroll_runs as r', 'r.id', '=', 'l.payroll_run_id')
                ->where('r.tenant_id', $tenantId)
                ->where('r.month', $month)
                ->where('r.status', '!=', 'reversed')
                ->whereNull('r.reversed_at')
                ->where('l.employee_id', $id)
                ->select('l.*')
                ->orderByDesc('r.id')
                ->first();
        }

        if ($postedLine) {
            $isPostedSnapshot = true;
            $basic = Money::round((float) $postedLine->basic);
            $allowances = Money::round((float) $postedLine->allowances);
            $gross = Money::round($basic + $allowances);
            $empSsc = Money::round((float) $postedLine->ssc_employee);
            $erSsc = Money::round((float) $postedLine->ssc_employer);
            $incomeTax = Money::round((float) ($postedLine->income_tax ?? 0));
            $otherDed = Money::round((float) ($postedLine->other_deductions ?? 0));
            $netPay = Money::round((float) $postedLine->net);
        } else {
            $basic = (float) ($employee->basic_salary ?? $employee->salary ?? 0);
            $allowances = (float) ($employee->allowances ?? 0);
            $otherDed = (float) ($employee->deductions ?? 0);
            $gross = Money::round($basic + $allowances);

            if ($sscConfigured) {
                $sscSubject = !empty($settings['ssc_include_allowances']) ? ($basic + $allowances) : $basic;
                $sscBase = $sscCap > 0 ? min($sscSubject, $sscCap) : $sscSubject;
                $empSsc = Money::round($sscBase * ($empSscPct / 100));
                $erSsc = Money::round($sscBase * ($erSscPct / 100));
            } else {
                $empSsc = 0.0;
                $erSsc = 0.0;
            }

            $incomeTax = $this->computePayslipIncomeTax($tenantId, $id, $month, $gross, $empSsc, $settings);
            $netPay = Money::round($gross - $empSsc - $incomeTax - $otherDed);
        }

        // QA-100: Guard negative netPay before passing to amountInWords
        $currency = $tenant->currency ?? 'JOD';
        $amountInWords = $netPay < 0
            ? (t('سالب ') . \App\Services\Platform\PrintTemplateService::amountInWords(abs($netPay), $currency, app()->getLocale()))
            : \App\Services\Platform\PrintTemplateService::amountInWords($netPay, $currency, app()->getLocale());

        return view('erp.hr.payslip', compact(
            'tenant', 'employee', 'month', 'basic', 'allowances', 'gross',
            'empSscPct', 'erSscPct', 'empSsc', 'erSsc', 'incomeTax', 'otherDed',
            'netPay', 'isPostedSnapshot', 'sscConfigured', 'amountInWords'
        ));
    }

    private function computePayslipIncomeTax(
        int $tenantId,
        int $employeeId,
        string $month,
        float $gross,
        float $empSsc,
        array $settings
    ): float {
        $brackets = $settings['income_tax_brackets'] ?? [];
        if (!is_array($brackets) || $brackets === []) {
            return 0.0;
        }

        try {
            $preview = app(\App\Services\Accounting\PayrollService::class)->preview($tenantId, $month);
            foreach ($preview['lines'] ?? [] as $line) {
                if ((int) ($line['employee_id'] ?? 0) === $employeeId) {
                    return Money::round((float) ($line['income_tax'] ?? 0));
                }
            }
        } catch (\Throwable) {
            // Fallback when payroll rates aren't saved yet, month is future, or employee is inactive
        }

        $monthlyExemptionFils = Money::toFils((float) ($settings['income_tax_monthly_exemption'] ?? 0));
        $empExemptionFils = 0;

        if (Schema::hasTable('system_preferences')) {
            $raw = (string) \App\Services\Accounting\InventoryService::pref('hr_tax_exemptions', '[]', $tenantId);
            $list = json_decode($raw, true);
            if (is_array($list)) {
                $targetYear = (int) substr($month, 0, 4);
                $annualFils = 0;
                foreach ($list as $item) {
                    if (!is_array($item) || (int) ($item['employee_id'] ?? 0) !== $employeeId) {
                        continue;
                    }
                    $annual = (float) ($item['annual_amount'] ?? $item['exemption_amount'] ?? 0);
                    if ($annual <= 0) {
                        continue;
                    }
                    $itemYear = isset($item['year']) && is_numeric($item['year'])
                        ? (int) $item['year']
                        : (!empty($item['voucher_date']) ? (int) substr((string) $item['voucher_date'], 0, 4) : $targetYear);
                    if ($itemYear === $targetYear) {
                        $annualFils += Money::toFils($annual);
                    }
                }
                $empExemptionFils = (int) round($annualFils / 12);
            }
        }

        $taxableFils = max(0, Money::toFils($gross) - Money::toFils($empSsc) - $monthlyExemptionFils - $empExemptionFils);
        if ($taxableFils <= 0) {
            return 0.0;
        }

        $tax = 0.0;
        $prev = 0;
        foreach ($brackets as $b) {
            $upto = isset($b['upto']) && $b['upto'] !== null && $b['upto'] !== '' ? Money::toFils((float) $b['upto']) : PHP_INT_MAX;
            $slice = min($taxableFils, $upto) - $prev;
            if ($slice > 0) {
                $tax += $slice * ((float) ($b['rate'] ?? 0)) / 100;
            }
            $prev = $upto;
            if ($taxableFils <= $upto) {
                break;
            }
        }

        return Money::fromFils((int) round($tax));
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
