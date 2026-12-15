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

    private function countActiveCampaigns(int $tenantId): int
    {
        $today = date('Y-m-d');

        return (int) DB::table('pos_campaigns')
            ->where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->where(function ($q) use ($today) {
                $q->whereNull('start_date')->orWhere('start_date', '<=', $today);
            })
            ->where(function ($q) use ($today) {
                $q->whereNull('end_date')->orWhere('end_date', '>=', $today);
            })
            ->count();
    }

    public function hub()
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant ? $tenant->id : 1);

        $campaignsCount = $this->countActiveCampaigns($tenantId);
        $tablesCount = DB::table('pos_tables')->where('tenant_id', $tenantId)->count();
        $currentShift = DB::table('pos_shifts')->where('tenant_id', $tenantId)->where('status', 'open')->first();
        $todaySales = (float) DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('type', 'sale')
            ->whereNull('reversed_at')
            ->whereDate('date', date('Y-m-d'))
            ->sum('grand_total');

        return view('erp.pos_hub', compact('tenant', 'campaignsCount', 'tablesCount', 'currentShift', 'todaySales'));
    }

    /**
     * Dedicated POS Checkout Endpoint (works for ALL tenants AND POS-only subscriptions).
     * Never hardcodes contact_id=1: auto-resolves/creates a tenant-scoped Walk-In customer,
     * posts balanced GL + stock COGS via PostingService, and updates the active shift live.
     */
    public function checkout(Request $request, \App\Services\Accounting\PostingService $postingService)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);

        $validated = $request->validate([
            'payment_method' => 'required|in:cash,card,credit,cheque',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'nullable|integer',
            'items.*.code' => 'nullable|string|max:50',
            'items.*.name' => 'nullable|string|max:150',
            'items.*.unit' => 'nullable|string|max:30',
            'items.*.qty' => 'required|numeric|min:0.001',
            'items.*.price' => 'required|numeric|min:0',
            'discount_total' => 'nullable|numeric|min:0',
            'table_id' => 'nullable|integer',
            'notes' => 'nullable|string|max:500',
        ]);

        // Resolve tenant-scoped Walk-In POS customer (never cross-tenant contact_id=1!)
        $walkIn = DB::table('contacts')
            ->where('tenant_id', $tenantId)
            ->whereIn('type', ['customer', 'both'])
            ->where(function ($q) {
                $q->where('name', 'like', '%نقدي%')->orWhere('name', 'like', '%Walk-In%');
            })
            ->first();

        if (!$walkIn) {
            $walkInId = DB::table('contacts')->insertGetId([
                'tenant_id' => $tenantId,
                'code' => 'POS-WALKIN-' . $tenantId,
                'name' => 'عميل نقدي (POS Walk-In)',
                'type' => 'customer',
                'phone' => '-',
                'balance' => 0.000,
                'credit_limit' => 0.000,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            $walkInId = (int) $walkIn->id;
        }

        try {
            $invoiceId = $postingService->createInvoice($tenant, [
                'contact_id' => $walkInId,
                'type' => 'sale',
                'payment_method' => $validated['payment_method'],
                'date' => date('Y-m-d'),
                'is_tax_inclusive' => false,
                'discount_total' => (float) ($validated['discount_total'] ?? 0),
                'items' => $validated['items'],
                'notes' => $validated['notes'] ?? 'فاتورة نقاط بيع كاشير سريعة (POS)',
            ]);

            $inv = DB::table('invoices')->where('id', $invoiceId)->first();

            // Update active open shift cash/card totals immediately
            $openShift = DB::table('pos_shifts')->where('tenant_id', $tenantId)->where('status', 'open')->first();
            if ($openShift && $inv) {
                $col = $validated['payment_method'] === 'card' ? 'card_sales' : 'cash_sales';
                $newCash = (float) $openShift->cash_sales + ($col === 'cash_sales' ? (float) $inv->grand_total : 0.0);
                $newCard = (float) $openShift->card_sales + ($col === 'card_sales' ? (float) $inv->grand_total : 0.0);
                DB::table('pos_shifts')->where('id', $openShift->id)->update([
                    'cash_sales' => round($newCash, 3),
                    'card_sales' => round($newCard, 3),
                    'expected_cash' => round((float) $openShift->opening_cash + $newCash, 3),
                    'updated_at' => now(),
                ]);
            }

            // Free restaurant table if checked out from floor map
            if (!empty($validated['table_id'])) {
                DB::table('pos_tables')
                    ->where('tenant_id', $tenantId)
                    ->where('id', (int) $validated['table_id'])
                    ->update(['status' => 'available', 'current_order_total' => 0, 'updated_at' => now()]);
            }

            return redirect()->route('erp.pos')
                ->with('success', t('تم إصدار فاتورة الكاشير (:no) بمبلغ :total وترحيل المخزون والقيد بنجاح!', [
                    'no' => $inv->invoice_no ?? $invoiceId,
                    'total' => number_format((float) ($inv->grand_total ?? 0), 3),
                ]))
                ->with('last_pos_invoice_id', $invoiceId);
        } catch (\App\Services\Accounting\AccountingException $e) {
            return redirect()->route('erp.pos')->with('error', \App\Support\ErrorSanitizer::message($e));
        } catch (\Throwable $e) {
            return redirect()->route('erp.pos')->with('error', \App\Support\ErrorSanitizer::message($e, 'pos.checkout'));
        }
    }

    public function campaigns()
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant ? $tenant->id : 1);
        $campaigns = DB::table('pos_campaigns')->where('tenant_id', $tenantId)->orderBy('id', 'desc')->get();
        $activeCount = $this->countActiveCampaigns($tenantId);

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
        if (!$shift) {
            return redirect()->route('erp.pos.shifts')->with('error', t('لا توجد وردية كاشير مفتوحة حالياً لإغلاقها.'));
        }

        $shiftCashSales = (float) DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('type', 'sale')
            ->whereNull('reversed_at')
            ->where('payment_method', 'cash')
            ->where('created_at', '>=', $shift->opened_at)
            ->sum('grand_total');

        $shiftCardSales = (float) DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('type', 'sale')
            ->whereNull('reversed_at')
            ->where('payment_method', 'card')
            ->where('created_at', '>=', $shift->opened_at)
            ->sum('grand_total');

        $openingCash = (float) ($shift->opening_cash ?? 0);
        $expectedCash = round($openingCash + $shiftCashSales, 3);
        $diff = round((float) $validated['actual_cash'] - $expectedCash, 3);

        DB::table('pos_shifts')->where('id', $shift->id)->update([
            'cash_sales' => round($shiftCashSales, 3),
            'card_sales' => round($shiftCardSales, 3),
            'expected_cash' => $expectedCash,
            'actual_cash' => round((float) $validated['actual_cash'], 3),
            'difference' => $diff,
            'closed_at' => now(),
            'status' => 'closed',
            'notes' => $validated['notes'] ?? $shift->notes,
            'updated_at' => now()
        ]);

        return redirect()->route('erp.pos.shifts')->with('success', t('تم إقفال وتسليم عهدة وردية الكاشير واستخراج تقرير Z-Report بنجاح!'));
    }

    public function options()
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $posOptions = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('system_preferences')) {
            $raw = DB::table('system_preferences')
                ->where('tenant_id', $tenantId)
                ->where('key', 'pos_options')
                ->value('value');
            if (is_string($raw) && $raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $posOptions = $decoded;
                }
            }
        }

        return view('erp.pos_options', compact('tenant', 'posOptions'));
    }

    public function storeOptions(Request $request)
    {
        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $payload = collect($request->except(['_token', '_method']))
            ->map(fn ($v) => is_string($v) ? trim($v) : $v)
            ->all();

        if (\Illuminate\Support\Facades\Schema::hasTable('system_preferences')) {
            $exists = DB::table('system_preferences')
                ->where('tenant_id', $tenantId)
                ->where('key', 'pos_options')
                ->exists();

            if ($exists) {
                DB::table('system_preferences')
                    ->where('tenant_id', $tenantId)
                    ->where('key', 'pos_options')
                    ->update(['value' => json_encode($payload, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
            } else {
                DB::table('system_preferences')->insert([
                    'tenant_id' => $tenantId,
                    'key' => 'pos_options',
                    'value' => json_encode($payload, JSON_UNESCAPED_UNICODE),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        return redirect()->route('erp.pos.options')->with('success', t('تم حفظ وتحديث خيارات وإعدادات نقاط البيع (POS) بنجاح!'));
    }

    public function reports(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant ? $tenant->id : 1);

        $from = (string) $request->query('from', date('Y-m-01'));
        $to = (string) $request->query('to', date('Y-m-d'));
        $paymentMethod = (string) $request->query('payment_method', 'all');
        $status = (string) $request->query('status', 'all');

        $q = DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('type', 'sale')
            ->whereNull('reversed_at')
            ->whereDate('date', '>=', $from)
            ->whereDate('date', '<=', $to);

        if ($paymentMethod !== '' && $paymentMethod !== 'all') {
            $q->where('payment_method', $paymentMethod);
        }
        if ($status !== '' && $status !== 'all') {
            $q->where('status', $status === 'completed' ? 'paid' : $status);
        }

        $invoices = $q->orderByDesc('id')->get();
        $summary = [
            'count' => $invoices->count(),
            'subtotal' => round((float) $invoices->sum('subtotal'), 3),
            'tax' => round((float) $invoices->sum('tax_total'), 3),
            'grand' => round((float) $invoices->sum('grand_total'), 3),
        ];

        return view('erp.pos_reports', compact('tenant', 'invoices', 'from', 'to', 'paymentMethod', 'status', 'summary'));
    }
}
