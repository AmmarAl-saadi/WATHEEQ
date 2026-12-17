<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenant;
use App\Services\Accounting\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PosController extends Controller
{
    use ResolvesTenant;

    public function index(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant ? $tenant->id : 1);
        $products = DB::table('products')->where('tenant_id', $tenantId)->get();
        $activeCampaigns = $this->activeCampaigns($tenantId);
        $currentShift = DB::table('pos_shifts')->where('tenant_id', $tenantId)->where('status', 'open')->first();

        $tableId = (int) $request->query('table_id', 0);
        $activeTable = null;
        if ($tableId > 0) {
            $activeTable = DB::table('pos_tables')
                ->where('tenant_id', $tenantId)
                ->where('id', $tableId)
                ->first();
        } elseif ($request->query('table')) {
            $activeTable = DB::table('pos_tables')
                ->where('tenant_id', $tenantId)
                ->where('table_number', (string) $request->query('table'))
                ->first();
        }

        return view('erp.pos', compact('tenant', 'products', 'activeCampaigns', 'activeTable', 'currentShift'));
    }

    private function activeCampaignsQuery(int $tenantId)
    {
        $today = date('Y-m-d');

        return DB::table('pos_campaigns')
            ->where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->where(function ($q) use ($today) {
                $q->whereNull('start_date')->orWhere('start_date', '<=', $today);
            })
            ->where(function ($q) use ($today) {
                $q->whereNull('end_date')->orWhere('end_date', '>=', $today);
            });
    }

    private function activeCampaigns(int $tenantId): Collection
    {
        return $this->activeCampaignsQuery($tenantId)
            ->orderByDesc('discount_rate')
            ->orderByDesc('points_multiplier')
            ->orderByDesc('id')
            ->get();
    }

    private function countActiveCampaigns(int $tenantId): int
    {
        return (int) $this->activeCampaignsQuery($tenantId)->count();
    }

    /**
     * Resolve eligible active campaign discount rate and loyalty points multiplier
     * for the current tenant, date, and payment method.
     *
     * @return array{campaign: ?object, discount_rate: float, points_multiplier: int}
     */
    private function resolveCampaignForCheckout(int $tenantId, string $paymentMethod, ?string $requestedCampaignId): array
    {
        if ($requestedCampaignId === 'none') {
            return ['campaign' => null, 'discount_rate' => 0.0, 'points_multiplier' => 1];
        }

        $eligible = $this->activeCampaigns($tenantId)->filter(function ($c) use ($paymentMethod) {
            if (($c->type ?? '') === 'cards_prices' && $paymentMethod !== 'card') {
                return false;
            }

            return true;
        })->values();

        if ($eligible->isEmpty()) {
            return ['campaign' => null, 'discount_rate' => 0.0, 'points_multiplier' => 1];
        }

        if (is_numeric($requestedCampaignId) && (int) $requestedCampaignId > 0) {
            $picked = $eligible->firstWhere('id', (int) $requestedCampaignId);
            if ($picked) {
                return [
                    'campaign' => $picked,
                    'discount_rate' => max(0.0, min(100.0, (float) ($picked->discount_rate ?? 0))),
                    'points_multiplier' => max(1, (int) ($picked->points_multiplier ?? 1)),
                ];
            }

            return ['campaign' => null, 'discount_rate' => 0.0, 'points_multiplier' => 1];
        }

        $bestDiscount = $eligible->sortByDesc(fn ($c) => (float) ($c->discount_rate ?? 0))->first();
        $maxMultiplier = max(1, (int) $eligible->max(fn ($c) => (int) ($c->points_multiplier ?? 1)));
        $primary = ($bestDiscount && (float) ($bestDiscount->discount_rate ?? 0) > 0)
            ? $bestDiscount
            : $eligible->sortByDesc(fn ($c) => (int) ($c->points_multiplier ?? 1))->first();

        return [
            'campaign' => $primary,
            'discount_rate' => max(0.0, min(100.0, (float) ($primary->discount_rate ?? 0))),
            'points_multiplier' => $maxMultiplier,
        ];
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
     * applies active POS campaign discounts server-side in integer fils, posts balanced GL + stock COGS,
     * updates the active shift live, and frees any linked table.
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
            'manual_discount' => 'nullable|numeric|min:0',
            'campaign_id' => 'nullable|string|max:30',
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

        // Recompute gross and active campaign discount strictly server-side in integer fils
        $grossFils = 0;
        foreach ($validated['items'] as $it) {
            $grossFils += Money::toFils(((float) $it['qty']) * ((float) $it['price']));
        }

        $campaignResolution = $this->resolveCampaignForCheckout(
            $tenantId,
            $validated['payment_method'],
            $validated['campaign_id'] ?? null
        );
        $appliedCampaign = $campaignResolution['campaign'];
        $appliedRate = $campaignResolution['discount_rate'];
        $pointsMultiplier = $campaignResolution['points_multiplier'];

        $campaignDiscountFils = $appliedRate > 0
            ? (int) round($grossFils * $appliedRate / 100)
            : 0;
        $manualDiscountFils = Money::toFils((float) ($validated['manual_discount'] ?? $validated['discount_total'] ?? 0));
        $totalDiscountFils = min(max(0, $campaignDiscountFils + $manualDiscountFils), $grossFils);

        $table = null;
        if (!empty($validated['table_id'])) {
            $table = DB::table('pos_tables')
                ->where('tenant_id', $tenantId)
                ->where('id', (int) $validated['table_id'])
                ->first();
        }

        $activeUserId = session('active_user_id');
        $cashierUser = $activeUserId
            ? DB::table('users')->where('tenant_id', $tenantId)->where('id', (int) $activeUserId)->first()
            : null;
        $cashierName = $cashierUser->name ?? null;

        try {
            $invoiceId = $postingService->createInvoice($tenant, [
                'contact_id' => $walkInId,
                'type' => 'sale',
                'payment_method' => $validated['payment_method'],
                'date' => date('Y-m-d'),
                'is_tax_inclusive' => false,
                'discount_total' => Money::fromFils($totalDiscountFils),
                'items' => $validated['items'],
                'notes' => $validated['notes'] ?? 'فاتورة نقاط بيع كاشير سريعة (POS)',
            ]);

            $inv = DB::table('invoices')->where('id', $invoiceId)->first();
            $loyaltyPoints = ($inv && $pointsMultiplier >= 1)
                ? (int) floor(((float) $inv->grand_total) * $pointsMultiplier)
                : 0;

            if (Schema::hasColumn('invoices', 'custom_data')) {
                $meta = [
                    'source' => 'pos',
                    'terminal' => 'POS-01',
                    'cashier_user_id' => $cashierUser ? (int) $cashierUser->id : null,
                    'cashier_name' => $cashierName,
                    'table_id' => $table ? (int) $table->id : null,
                    'table_number' => $table->table_number ?? null,
                    'campaign_id' => $appliedCampaign ? (int) $appliedCampaign->id : null,
                    'campaign_title' => $appliedCampaign->title ?? null,
                    'campaign_discount_rate' => $appliedRate,
                    'campaign_discount_amount' => Money::fromFils($campaignDiscountFils),
                    'points_multiplier' => $pointsMultiplier,
                    'loyalty_points_earned' => $loyaltyPoints,
                ];
                DB::table('invoices')->where('id', $invoiceId)->update([
                    'custom_data' => json_encode($meta, JSON_UNESCAPED_UNICODE),
                ]);
            }

            // Update active open shift cash/card totals immediately (credit/cheque do not affect cash drawer or card terminal)
            if ($inv && in_array($validated['payment_method'], ['cash', 'card'], true)) {
                DB::transaction(function () use ($tenantId, $validated, $inv): void {
                    $openShift = DB::table('pos_shifts')
                        ->where('tenant_id', $tenantId)
                        ->where('status', 'open')
                        ->orderByDesc('id')
                        ->lockForUpdate()
                        ->first();
                    if ($openShift) {
                        $newCash = (float) $openShift->cash_sales + ($validated['payment_method'] === 'cash' ? (float) $inv->grand_total : 0.0);
                        $newCard = (float) $openShift->card_sales + ($validated['payment_method'] === 'card' ? (float) $inv->grand_total : 0.0);
                        DB::table('pos_shifts')->where('id', $openShift->id)->update([
                            'cash_sales' => Money::round($newCash),
                            'card_sales' => Money::round($newCard),
                            'expected_cash' => Money::round((float) $openShift->opening_cash + $newCash),
                            'updated_at' => now(),
                        ]);
                    }
                });
            }

            // Free restaurant table if checked out from floor map
            if ($table) {
                DB::table('pos_tables')
                    ->where('tenant_id', $tenantId)
                    ->where('id', (int) $table->id)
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
            'notes' => 'nullable|string|max:500',
        ]);

        DB::table('pos_campaigns')->insert(array_merge($validated, [
            'tenant_id' => $tenantId,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]));

        return redirect()->route('erp.pos.campaigns')->with('success', t('تم إنشاء وتفعيل الحملة الترويجية ونقاط البيع بنجاح!'));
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
            'notes' => 'nullable|string|max:500',
        ]);

        $openingBal = Money::round((float) ($validated['opening_balance'] ?? 50.00));

        DB::table('pos_shifts')->insert([
            'tenant_id' => $tenantId,
            'shift_no' => 'SHF-' . date('Ymd') . '-' . rand(100, 999),
            'cashier_name' => $user->name ?? t('الكاشير الرئيسي'),
            'opening_cash' => $openingBal,
            'cash_sales' => 0.000,
            'card_sales' => 0.000,
            'expected_cash' => $openingBal,
            'actual_cash' => null,
            'difference' => 0.000,
            'opened_at' => now(),
            'status' => 'open',
            'notes' => $validated['notes'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('erp.pos.shifts')->with('success', t('تم فتح وردية كاشير جديدة وتسجيل العهدة الافتتاحية بنجاح!'));
    }

    public function closeShift(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $validated = $request->validate([
            'actual_cash' => 'required|numeric|min:0',
            'notes' => 'nullable|string|max:500',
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
        $expectedCash = Money::round($openingCash + $shiftCashSales);
        $actualCash = Money::round((float) $validated['actual_cash']);
        $diff = Money::round($actualCash - $expectedCash);

        DB::table('pos_shifts')->where('id', $shift->id)->update([
            'cash_sales' => Money::round($shiftCashSales),
            'card_sales' => Money::round($shiftCardSales),
            'expected_cash' => $expectedCash,
            'actual_cash' => $actualCash,
            'difference' => $diff,
            'closed_at' => now(),
            'status' => 'closed',
            'notes' => $validated['notes'] ?? $shift->notes,
            'updated_at' => now(),
        ]);

        return redirect()->route('erp.pos.shifts')->with('success', t('تم إقفال وتسليم عهدة وردية الكاشير واستخراج تقرير Z-Report بنجاح!'));
    }

    public function options()
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $posOptions = [];
        if (Schema::hasTable('system_preferences')) {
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

        if (Schema::hasTable('system_preferences')) {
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
        $reportType = (string) $request->query('report', 'invoices');
        $paymentMethod = (string) $request->query('payment_method', $reportType === 'credit_cards' ? 'card' : 'all');
        $status = (string) $request->query('status', $reportType === 'pending_tables' ? 'unpaid' : 'all');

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
        $invoiceIds = $invoices->pluck('id')->all();

        // Batch-load issuing cashier names from audit_logs, users, and pos_shifts (zero N+1)
        $usersById = DB::table('users')
            ->where('tenant_id', $tenantId)
            ->pluck('name', 'id');

        $auditCashiers = empty($invoiceIds)
            ? collect()
            : DB::table('audit_logs')
                ->where('tenant_id', $tenantId)
                ->where('auditable_type', 'invoice')
                ->where('action', 'invoice.created')
                ->whereIn('auditable_id', $invoiceIds)
                ->get()
                ->keyBy('auditable_id');

        $shifts = DB::table('pos_shifts')
            ->where('tenant_id', $tenantId)
            ->orderByDesc('id')
            ->get();

        $invoices = $invoices->map(function ($inv) use ($usersById, $auditCashiers, $shifts) {
            $meta = [];
            if (!empty($inv->custom_data)) {
                $decoded = is_string($inv->custom_data) ? json_decode($inv->custom_data, true) : (array) $inv->custom_data;
                if (is_array($decoded)) {
                    $meta = $decoded;
                }
            }

            $invTime = (string) ($inv->created_at ?? '');
            $matchedShift = null;
            if ($invTime !== '') {
                $matchedShift = $shifts->first(function ($s) use ($invTime) {
                    $afterOpen = !empty($s->opened_at) && $invTime >= (string) $s->opened_at;
                    $beforeClose = empty($s->closed_at) || $invTime <= (string) $s->closed_at;

                    return $afterOpen && $beforeClose;
                });
            }

            $notesStr = (string) ($inv->notes ?? '');
            $isPos = str_starts_with(strtoupper((string) $inv->invoice_no), 'POS')
                || (($meta['source'] ?? '') === 'pos')
                || str_contains($notesStr, 'POS')
                || str_contains($notesStr, 'نقاط بيع')
                || str_contains($notesStr, 'كاشير')
                || $matchedShift !== null;

            $audit = $auditCashiers->get($inv->id);
            $cashierName = $meta['cashier_name'] ?? null;
            if (!$cashierName && !empty($meta['cashier_user_id'])) {
                $cashierName = $usersById->get((int) $meta['cashier_user_id']);
            }
            if (!$cashierName && $audit) {
                $cashierName = $audit->user_name ?: ($audit->user_id ? $usersById->get((int) $audit->user_id) : null);
            }
            if (!$cashierName && $matchedShift) {
                $cashierName = $matchedShift->cashier_name;
            }

            $inv->pos_meta = $meta;
            $inv->is_pos = $isPos;
            $inv->terminal_label = $meta['terminal'] ?? ($isPos ? 'POS-01' : t('فوترة مباشرة'));
            $inv->cashier_display = $cashierName ?: t('كاشير الصالة');
            $inv->table_label = $meta['table_number'] ?? null;
            $inv->campaign_label = $meta['campaign_title'] ?? null;
            $inv->loyalty_points = (int) ($meta['loyalty_points_earned'] ?? 0);

            return $inv;
        });

        $summary = [
            'count' => $invoices->count(),
            'subtotal' => Money::round((float) $invoices->sum('subtotal')),
            'tax' => Money::round((float) $invoices->sum('tax_total')),
            'discount' => Money::round((float) $invoices->sum('discount_total')),
            'grand' => Money::round((float) $invoices->sum('grand_total')),
        ];

        $reportData = $this->buildPosReportAnalytics($tenantId, $reportType, $invoices, $invoiceIds, $shifts);

        return view('erp.pos_reports', compact(
            'tenant',
            'invoices',
            'from',
            'to',
            'paymentMethod',
            'status',
            'summary',
            'reportType',
            'reportData'
        ));
    }

    /**
     * Build real database-backed analytical breakdowns for each of the 15 POS Hub report tiles.
     *
     * @return array<string, mixed>
     */
    private function buildPosReportAnalytics(int $tenantId, string $reportType, Collection $invoices, array $invoiceIds, Collection $shifts): array
    {
        $catalog = [
            'invoices' => t('كشف فواتير POS'),
            'transactions' => t('كشف حركات الفواتير'),
            'item_totals' => t('مجاميع حركات الأصناف'),
            'points_earned' => t('تقرير حملة نقاط'),
            'points_redeemed' => t('تقرير سحب نقاط'),
            'stock_movements' => t('حركة الأصناف POS'),
            'invoice_times' => t('كشف أوقات الفواتير'),
            'pending_tables' => t('كشف فواتير معلقة'),
            'cash_drawer' => t('تقرير العهدة والدرج'),
            'cashbox_statement' => t('كشف حساب صندوق POS'),
            'monthly_sales' => t('نسب المبيعات الشهرية'),
            'drawer_openings' => t('تقرير فتح الصندوق'),
            'credit_cards' => t('بطاقات الائتمان'),
            'staff_times' => t('تقرير الأرقام والأوقات'),
            'sales_margins' => t('تقرير نسب المبيعات'),
        ];

        $title = $catalog[$reportType] ?? $catalog['invoices'];
        $rows = collect();
        $mode = 'summary';

        if (in_array($reportType, ['item_totals', 'stock_movements', 'sales_margins'], true) && !empty($invoiceIds)) {
            $mode = 'items';
            $rows = DB::table('invoice_items as ii')
                ->leftJoin('products as p', 'p.id', '=', 'ii.product_id')
                ->whereIn('ii.invoice_id', $invoiceIds)
                ->select(
                    'ii.item_name',
                    DB::raw("COALESCE(p.code, '-') as code"),
                    DB::raw('SUM(ii.quantity) as total_qty'),
                    DB::raw('SUM(ii.total) as total_amount'),
                    DB::raw('SUM(ii.quantity * COALESCE(p.cost_price, 0)) as total_cost')
                )
                ->groupBy('ii.item_name', 'p.code')
                ->orderByDesc('total_amount')
                ->get();
        } elseif ($reportType === 'invoice_times') {
            $mode = 'times';
            $rows = $invoices->groupBy(function ($inv) {
                $ts = (string) ($inv->created_at ?? '');

                return strlen($ts) >= 13 ? substr($ts, 11, 2) . ':00' : '00:00';
            })->map(fn ($grp, $hour) => (object) [
                'label' => $hour,
                'count' => $grp->count(),
                'total' => Money::round((float) $grp->sum('grand_total')),
            ])->sortBy('label')->values();
        } elseif ($reportType === 'pending_tables') {
            $mode = 'tables';
            $rows = DB::table('pos_tables')
                ->where('tenant_id', $tenantId)
                ->whereIn('status', ['occupied', 'reserved'])
                ->orderBy('table_number')
                ->get();
        } elseif (in_array($reportType, ['cash_drawer', 'drawer_openings'], true)) {
            $mode = 'shifts';
            $rows = $shifts->take(20)->values();
        } elseif ($reportType === 'staff_times') {
            $mode = 'staff';
            $rows = $invoices->groupBy('cashier_display')->map(fn ($grp, $name) => (object) [
                'cashier' => $name,
                'count' => $grp->count(),
                'cash_total' => Money::round((float) $grp->where('payment_method', 'cash')->sum('grand_total')),
                'card_total' => Money::round((float) $grp->where('payment_method', 'card')->sum('grand_total')),
                'total' => Money::round((float) $grp->sum('grand_total')),
            ])->sortByDesc('total')->values();
        } elseif ($reportType === 'monthly_sales') {
            $mode = 'months';
            $rows = $invoices->groupBy(fn ($inv) => substr((string) ($inv->date ?? date('Y-m-d')), 0, 7))
                ->map(fn ($grp, $month) => (object) [
                    'month' => $month,
                    'count' => $grp->count(),
                    'subtotal' => Money::round((float) $grp->sum('subtotal')),
                    'tax' => Money::round((float) $grp->sum('tax_total')),
                    'total' => Money::round((float) $grp->sum('grand_total')),
                ])->sortByDesc('month')->values();
        } elseif (in_array($reportType, ['points_earned', 'points_redeemed'], true)) {
            $mode = 'campaigns';
            $rows = DB::table('pos_campaigns')
                ->where('tenant_id', $tenantId)
                ->orderByDesc('id')
                ->get();
        }

        return [
            'title' => $title,
            'mode' => $mode,
            'rows' => $rows,
            'cash_total' => Money::round((float) $invoices->where('payment_method', 'cash')->sum('grand_total')),
            'card_total' => Money::round((float) $invoices->where('payment_method', 'card')->sum('grand_total')),
            'credit_total' => Money::round((float) $invoices->where('payment_method', 'credit')->sum('grand_total')),
            'points_total' => (int) $invoices->sum('loyalty_points'),
        ];
    }

    public function zReport(int $id)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant ? $tenant->id : 1);

        $shift = DB::table('pos_shifts')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->first();

        if (!$shift) {
            abort(404);
        }

        $invQuery = DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('type', 'sale')
            ->whereNull('reversed_at')
            ->where('created_at', '>=', $shift->opened_at);

        if (!empty($shift->closed_at)) {
            $invQuery->where('created_at', '<=', $shift->closed_at);
        }

        $shiftInvoices = $invQuery->get();

        $cashInvoices = $shiftInvoices->where('payment_method', 'cash');
        $cardInvoices = $shiftInvoices->where('payment_method', 'card');
        $otherInvoices = $shiftInvoices->whereNotIn('payment_method', ['cash', 'card']);

        $shiftMetrics = [
            'invoice_count' => $shiftInvoices->count(),
            'subtotal' => Money::round((float) $shiftInvoices->sum('subtotal')),
            'tax_total' => Money::round((float) $shiftInvoices->sum('tax_total')),
            'discount_total' => Money::round((float) $shiftInvoices->sum('discount_total')),
            'grand_total' => Money::round((float) $shiftInvoices->sum('grand_total')),
            'cash_count' => $cashInvoices->count(),
            'card_count' => $cardInvoices->count(),
            'other_count' => $otherInvoices->count(),
            'other_sales' => Money::round((float) $otherInvoices->sum('grand_total')),
            'total_sales' => Money::round((float) $shift->cash_sales + (float) $shift->card_sales + (float) $otherInvoices->sum('grand_total')),
        ];

        return view('erp.pos.z_report', compact('tenant', 'shift', 'shiftMetrics'));
    }
}
