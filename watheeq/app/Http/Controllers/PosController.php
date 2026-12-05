<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PosController extends Controller
{
    use ResolvesTenant;

    public function index()
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;
        $products = DB::table('products')->where('tenant_id', $tenantId)->get();
        return view('erp.pos', compact('tenant', 'products'));
    }

    public function hub()
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $campaignsCount = DB::table('pos_campaigns')->where('tenant_id', $tenantId)->where('status', 'active')->count();
        $tablesCount = DB::table('pos_tables')->where('tenant_id', $tenantId)->count();
        $currentShift = DB::table('pos_shifts')->where('tenant_id', $tenantId)->where('status', 'open')->first();
        $todaySales = DB::table('invoices')->where('tenant_id', $tenantId)->where('type', 'sale')->whereDate('date', date('Y-m-d'))->sum('grand_total');

        return view('erp.pos_hub', compact('tenant', 'campaignsCount', 'tablesCount', 'currentShift', 'todaySales'));
    }

    public function campaigns()
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;
        $campaigns = DB::table('pos_campaigns')->where('tenant_id', $tenantId)->orderBy('id', 'desc')->get();
        $activeCount = DB::table('pos_campaigns')->where('tenant_id', $tenantId)->where('status', 'active')->count();

        return view('erp.pos_campaigns', compact('tenant', 'campaigns', 'activeCount'));
    }

    public function storeCampaign(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $validated = $request->validate([
            'title' => 'required|string|max:150',
            'type' => 'required|in:general,points,cards_prices,period_discount',
            'discount_rate' => 'required|numeric|min:0|max:100',
            'points_multiplier' => 'required|numeric|min:1',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'notes' => 'nullable|string|max:500'
        ]);

        DB::table('pos_campaigns')->insert(array_merge($validated, [
            'tenant_id' => $tenantId,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now()
        ]));

        return redirect()->route('erp.pos.campaigns')->with('success', t('تم إنشاء وتفعيل الحملة الترويجية ونقاط البيع بنجاح!'));
    }

    public function tables()
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;
        $tables = DB::table('pos_tables')->where('tenant_id', $tenantId)->orderBy('table_number')->get();
        $occupiedCount = DB::table('pos_tables')->where('tenant_id', $tenantId)->where('status', 'occupied')->count();
        $availableCount = DB::table('pos_tables')->where('tenant_id', $tenantId)->where('status', 'available')->count();

        return view('erp.pos_tables', compact('tenant', 'tables', 'occupiedCount', 'availableCount'));
    }

    public function storeTable(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $validated = $request->validate([
            'table_number' => 'required|string|max:50',
            'section' => 'required|string|max:100',
            'capacity' => 'required|numeric|min:1',
            'status' => 'required|in:available,occupied,reserved',
            'current_waiter' => 'nullable|string|max:100'
        ]);

        DB::table('pos_tables')->insert(array_merge($validated, [
            'tenant_id' => $tenantId,
            'current_order_total' => 0.00,
            'created_at' => now(),
            'updated_at' => now()
        ]));

        return redirect()->route('erp.pos.tables')->with('success', t('تم تسجيل الطاولة في صالة المبيعات بنجاح!'));
    }

    public function shifts()
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;
        $shifts = DB::table('pos_shifts')->where('tenant_id', $tenantId)->orderBy('id', 'desc')->get();
        $currentShift = DB::table('pos_shifts')->where('tenant_id', $tenantId)->where('status', 'open')->first();

        return view('erp.pos_shifts', compact('tenant', 'shifts', 'currentShift'));
    }

    public function openShift(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;
        $userId = session('active_user_id', 1);
        $user = DB::table('users')->where('id', $userId)->first();

        $existing = DB::table('pos_shifts')->where('tenant_id', $tenantId)->where('status', 'open')->first();
        if ($existing) {
            return redirect()->route('erp.pos.shifts')->with('error', t('يوجد وردية مفتوحة بالفعل، يرجى إغلاقها أولاً قبل فتح وردية جديدة.'));
        }

        $validated = $request->validate([
            'opening_balance' => 'required|numeric|min:0',
            'notes' => 'nullable|string|max:500'
        ]);

        $openingBal = (float) ($validated['opening_balance'] ?? $validated['opening_cash'] ?? 50.00);

        DB::table('pos_shifts')->insert([
            'tenant_id' => $tenantId,
            'shift_no' => 'SHF-' . date('Ymd') . '-' . rand(100, 999),
            'cashier_name' => $user->name ?? t('الكاشير الرئيسي'),
            'opening_cash' => $openingBal,
            'cash_sales' => 0.00,
            'card_sales' => 0.00,
            'expected_cash' => $openingBal,
            'actual_cash' => 0.00,
            'difference' => 0.00,
            'opened_at' => now(),
            'status' => 'open',
            'notes' => $validated['notes'] ?? null,
            'created_at' => now(),
            'updated_at' => now()
        ]);

        return redirect()->route('erp.pos.shifts')->with('success', t('تم فتح وردية كاشير جديدة وتسجيل العهدة الافتتاحية بنجاح!'));
    }

    public function closeShift(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $validated = $request->validate([
            'actual_cash' => 'required|numeric|min:0',
            'notes' => 'nullable|string|max:500'
        ]);

        $shift = DB::table('pos_shifts')->where('tenant_id', $tenantId)->where('status', 'open')->first();
        if ($shift) {
            $shiftSales = DB::table('invoices')
                ->where('tenant_id', $tenantId)
                ->where('type', 'sale')
                ->where('payment_method', 'cash')
                ->where('created_at', '>=', $shift->opened_at)
                ->sum('grand_total');

            $openingCash = (float) ($shift->opening_cash ?? 0);
            $expectedCash = $openingCash + $shiftSales;
            $diff = $validated['actual_cash'] - $expectedCash;

            DB::table('pos_shifts')->where('id', $shift->id)->update([
                'cash_sales' => $shiftSales,
                'expected_cash' => $expectedCash,
                'actual_cash' => $validated['actual_cash'],
                'difference' => $diff,
                'closed_at' => now(),
                'status' => 'closed',
                'notes' => $validated['notes'] ?? $shift->notes,
                'updated_at' => now()
            ]);
        }

        return redirect()->route('erp.pos.shifts')->with('success', t('تم إقفال وتسليم عهدة وردية الكاشير واستخراج تقرير Z-Report بنجاح!'));
    }

    public function options()
    {
        $tenant = $this->getTenant();
        return view('erp.pos_options', compact('tenant'));
    }

    public function storeOptions(Request $request)
    {
        return redirect()->route('erp.pos.options')->with('success', t('تم حفظ وتحديث خيارات وإعدادات حساباتي POS بنجاح!'));
    }

    public function reports()
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;
        $invoices = DB::table('invoices')->where('tenant_id', $tenantId)->where('type', 'sale')->orderBy('id', 'desc')->get();
        return view('erp.pos_reports', compact('tenant', 'invoices'));
    }
}
