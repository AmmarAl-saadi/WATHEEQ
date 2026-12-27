<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenant;
use App\Services\Accounting\AccountingException;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\Money;
use App\Services\Accounting\PostingService;
use App\Support\ErrorSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PosController extends Controller
{
    use ResolvesTenant;

    /**
     * Load tenant POS options merged with clean commercial defaults (QA-054).
     *
     * @return array<string, mixed>
     */
    private function loadPosOptions(int $tenantId): array
    {
        $defaults = [
            'print_header_1' => 'أهلاً وسهلاً بكم في متجرنا',
            'print_header_2' => 'البضاعة المباعة ترد وتستبدل خلال 3 أيام',
            'logo_width' => '80',
            'logo_height' => '120',
            'auto_print_after_pay' => '1',
            'receipt_copies' => '1',
            'print_tax_invoice' => '1',
            'kitchen_print_command' => 'لا',
            'show_original_no_kitchen' => '0',
            'open_cash_drawer' => '1',
            'pos_discount_type' => 'value_or_pct',
            'service_charge_pct' => '0.0',
            'calc_change_all_currencies' => '1',
            'allow_partial_payment' => '1',
            'negative_sale_as_return' => '0',
            'loyalty_campaign_active' => '1',
            'takeaway_default' => '1',
            'table_color_minutes_before' => '20',
            'tables_per_row' => '10',
            'items_per_row' => '4',
            'pos_tax_inclusive_default' => '0',
            'default_customer_id' => '',
            'allow_checkout_without_shift' => '0',
            'drag_drop_tables' => '1',
            'auto_sync_accounting' => '1',
            'show_customer_search' => '1',
            'show_discount_button' => '1',
            'show_product_image' => '0',
            'show_pending_bills' => '1',
            'terminal_code' => 'POS-01',
            'terminal_name' => 'كاشير نقطة البيع الرئيسي',
            'terminal_warehouse' => 'المستودع الرئيسي',
            'terminal_cashbox' => 'صندوق كاشير 1',
            'terminal_printer' => 'Thermal 80mm (USB)',
        ];

        if (Schema::hasTable('system_preferences')) {
            $raw = DB::table('system_preferences')
                ->where('tenant_id', $tenantId)
                ->where('key', 'pos_options')
                ->value('value');
            if (is_string($raw) && $raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    return array_merge($defaults, $decoded);
                }
            }
        }

        return $defaults;
    }

    /**
     * Restrict an invoices query strictly to POS sales (never mixing B2B back-office invoices — QA-055).
     */
    private function scopePosInvoices($query, ?object $shift = null): void
    {
        $hasSource = Schema::hasColumn('invoices', 'source');
        $hasShiftId = Schema::hasColumn('invoices', 'pos_shift_id');
        $hasCustom = Schema::hasColumn('invoices', 'custom_data');

        if ($shift !== null) {
            $query->where(function ($sub) use ($shift, $hasSource, $hasShiftId, $hasCustom) {
                if ($hasShiftId) {
                    $sub->where('pos_shift_id', (int) $shift->id);
                }
                // Fallback for legacy POS invoices inserted before pos_shift_id was populated
                $sub->orWhere(function ($legacy) use ($shift, $hasSource, $hasShiftId, $hasCustom) {
                    if ($hasShiftId) {
                        $legacy->whereNull('pos_shift_id');
                    }
                    $legacy->where(function ($posMark) use ($hasSource, $hasCustom) {
                        if ($hasSource) {
                            $posMark->where('source', 'pos');
                        }
                        if ($hasCustom) {
                            $posMark->orWhere('custom_data', 'like', '%"source":"pos"%');
                        }
                    });
                    if (!empty($shift->opened_at)) {
                        $legacy->where('created_at', '>=', $shift->opened_at);
                    }
                    if (!empty($shift->closed_at)) {
                        $legacy->where('created_at', '<=', $shift->closed_at);
                    }
                });
            });

            return;
        }

        $query->where(function ($posMark) use ($hasSource, $hasShiftId, $hasCustom) {
            if ($hasSource) {
                $posMark->where('source', 'pos');
            }
            if ($hasShiftId) {
                $posMark->orWhereNotNull('pos_shift_id');
            }
            if ($hasCustom) {
                $posMark->orWhere('custom_data', 'like', '%"source":"pos"%');
            }
        });
    }

    /**
     * Split an invoice's paid cash & card portions (supports split Cash+Card POS sales).
     *
     * @return array{cash: float, card: float, other: float}
     */
    private function extractInvoicePaymentParts(object $inv): array
    {
        $grand = (float) ($inv->grand_total ?? 0);
        $meta = [];
        if (!empty($inv->custom_data)) {
            $decoded = is_string($inv->custom_data) ? json_decode($inv->custom_data, true) : (array) $inv->custom_data;
            if (is_array($decoded)) {
                $meta = $decoded;
            }
        }

        if (($meta['payment_mode'] ?? '') === 'split') {
            $cashPart = Money::round(max(0.0, (float) ($meta['split_cash_amount'] ?? 0)));
            $cardPart = Money::round(max(0.0, (float) ($meta['split_card_amount'] ?? max(0.0, $grand - $cashPart))));
            return ['cash' => $cashPart, 'card' => $cardPart, 'other' => 0.0];
        }

        return match ((string) ($inv->payment_method ?? 'cash')) {
            'cash' => ['cash' => Money::round($grand), 'card' => 0.0, 'other' => 0.0],
            'card' => ['cash' => 0.0, 'card' => Money::round($grand), 'other' => 0.0],
            default => ['cash' => 0.0, 'card' => 0.0, 'other' => Money::round($grand)],
        };
    }

    public function index(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant ? $tenant->id : 1);
        $products = DB::table('products')->where('tenant_id', $tenantId)->orderBy('name')->get();
        $activeCampaigns = $this->activeCampaigns($tenantId);
        $currentShift = DB::table('pos_shifts')->where('tenant_id', $tenantId)->where('status', 'open')->orderByDesc('id')->first();
        $posOptions = $this->loadPosOptions($tenantId);

        $customers = DB::table('contacts')
            ->where('tenant_id', $tenantId)
            ->whereIn('type', ['customer', 'both'])
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'phone', 'balance', 'credit_limit']);

        $recentQuery = DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('type', 'sale');
        $this->scopePosInvoices($recentQuery, $currentShift);
        $recentPosInvoices = $recentQuery
            ->orderByDesc('id')
            ->limit(12)
            ->get(['id', 'invoice_no', 'date', 'created_at', 'contact_name', 'payment_method', 'grand_total', 'reversed_at', 'custom_data']);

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

        return view('erp.pos', compact(
            'tenant',
            'products',
            'activeCampaigns',
            'activeTable',
            'currentShift',
            'posOptions',
            'customers',
            'recentPosInvoices'
        ));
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
        $currentShift = DB::table('pos_shifts')->where('tenant_id', $tenantId)->where('status', 'open')->orderByDesc('id')->first();

        $salesQuery = DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('type', 'sale')
            ->whereNull('reversed_at')
            ->whereDate('date', date('Y-m-d'));
        $this->scopePosInvoices($salesQuery);
        $todaySales = (float) $salesQuery->sum('grand_total');

        return view('erp.pos_hub', compact('tenant', 'campaignsCount', 'tablesCount', 'currentShift', 'todaySales'));
    }

    /**
     * Dedicated POS Checkout Endpoint (works for ALL tenants AND POS-only subscriptions).
     * Consumes $posOptions (tax-inclusive, default customer, receipt copies, terminal code, loyalty),
     * sets pos_shift_id & source='pos' strictly for shift isolation, supports per-item VAT (0%/4%/16%),
     * split Cash+Card payments with 0.000 GL drift, manual item/cart discounts, and cash change tracking.
     */
    public function checkout(Request $request, PostingService $postingService)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $posOptions = $this->loadPosOptions($tenantId);

        $validated = $request->validate([
            'payment_method' => 'required|in:cash,card,credit,cheque,split',
            'customer_id' => 'nullable|integer',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'nullable|integer',
            'items.*.code' => 'nullable|string|max:50',
            'items.*.name' => 'nullable|string|max:150',
            'items.*.unit' => 'nullable|string|max:30',
            'items.*.qty' => 'required|numeric|min:0.001',
            'items.*.price' => 'required|numeric|min:0',
            'items.*.discount_pct' => 'nullable|numeric|min:0|max:100',
            'items.*.tax_rate' => 'nullable|numeric|min:0|max:100',
            'discount_total' => 'nullable|numeric|min:0',
            'manual_discount' => 'nullable|numeric|min:0',
            'manual_discount_type' => 'nullable|in:amount,percent',
            'cash_tendered' => 'nullable|numeric|min:0',
            'split_cash_amount' => 'nullable|numeric|min:0',
            'split_card_amount' => 'nullable|numeric|min:0',
            'campaign_id' => 'nullable|string|max:30',
            'table_id' => 'nullable|integer',
            'notes' => 'nullable|string|max:500',
        ]);

        // Shift guard (QA-056): require open shift unless explicitly configured otherwise in POS options
        $openShift = DB::table('pos_shifts')
            ->where('tenant_id', $tenantId)
            ->where('status', 'open')
            ->orderByDesc('id')
            ->first();

        if (!$openShift && ($posOptions['allow_checkout_without_shift'] ?? '0') !== '1') {
            return redirect()->route('erp.pos')
                ->with('error', t('الوردية مغلقة — يرجى فتح وردية كاشير أولاً قبل إصدار فواتير نقاط البيع.'));
        }

        // Resolve customer: explicit customer_id -> posOptions.default_customer_id -> tenant Walk-In POS customer
        $selectedContactId = !empty($validated['customer_id'])
            ? (int) $validated['customer_id']
            : (!empty($posOptions['default_customer_id']) ? (int) $posOptions['default_customer_id'] : 0);

        $contactId = 0;
        if ($selectedContactId > 0) {
            $chosenContact = DB::table('contacts')
                ->where('tenant_id', $tenantId)
                ->where('id', $selectedContactId)
                ->first();
            if ($chosenContact) {
                $contactId = (int) $chosenContact->id;
            }
        }

        if ($contactId === 0) {
            $walkIn = DB::table('contacts')
                ->where('tenant_id', $tenantId)
                ->whereIn('type', ['customer', 'both'])
                ->where(function ($q) {
                    $q->where('name', 'like', '%نقدي%')->orWhere('name', 'like', '%Walk-In%');
                })
                ->first();

            if (!$walkIn) {
                $contactId = DB::table('contacts')->insertGetId([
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
                $contactId = (int) $walkIn->id;
            }
        }

        // Hydrate authoritative per-item VAT (0%/4%/16% Jordan pharmacy/grocery support) & per-item discount
        $productIds = collect($validated['items'])
            ->pluck('product_id')
            ->filter(fn ($v) => is_numeric($v) && (int) $v > 0)
            ->map(fn ($v) => (int) $v)
            ->unique()
            ->all();

        $productsById = empty($productIds)
            ? collect()
            : DB::table('products')->where('tenant_id', $tenantId)->whereIn('id', $productIds)->get()->keyBy('id');

        $preparedItems = [];
        $grossFils = 0;
        $hasTaxExemptCol = Schema::hasColumn('products', 'is_tax_exempt');
        $hasTaxRateCol = Schema::hasColumn('products', 'tax_rate');

        foreach ($validated['items'] as $it) {
            $qty = round((float) $it['qty'], 3);
            $rawPrice = (float) $it['price'];
            $lineDiscPct = max(0.0, min(100.0, (float) ($it['discount_pct'] ?? 0)));
            $effectivePrice = $lineDiscPct > 0
                ? Money::round($rawPrice * (1 - ($lineDiscPct / 100)))
                : Money::round($rawPrice);

            $prod = !empty($it['product_id']) ? $productsById->get((int) $it['product_id']) : null;
            $itemTaxRate = null;
            if ($prod) {
                if ($hasTaxExemptCol && !empty($prod->is_tax_exempt)) {
                    $itemTaxRate = 0.0;
                } elseif ($hasTaxRateCol && $prod->tax_rate !== null) {
                    $itemTaxRate = (float) $prod->tax_rate;
                }
            } elseif (isset($it['tax_rate']) && is_numeric($it['tax_rate'])) {
                $itemTaxRate = max(0.0, min(100.0, (float) $it['tax_rate']));
            }

            $row = [
                'product_id' => $it['product_id'] ?? null,
                'code' => $it['code'] ?? null,
                'name' => $it['name'] ?? ($prod->name ?? t('صنف')),
                'unit' => $it['unit'] ?? ($prod->unit ?? t('قطعة')),
                'qty' => $qty,
                'price' => $effectivePrice,
            ];
            if ($itemTaxRate !== null) {
                $row['tax_rate'] = $itemTaxRate;
            }
            $preparedItems[] = $row;
            $grossFils += Money::toFils($qty * $effectivePrice);
        }

        // Resolve active campaign server-side in integer fils
        $campaignPayMethod = $validated['payment_method'] === 'split'
            ? (((float) ($validated['split_card_amount'] ?? 0) > 0 && (float) ($validated['split_cash_amount'] ?? 0) <= 0) ? 'card' : 'cash')
            : $validated['payment_method'];

        $campaignResolution = $this->resolveCampaignForCheckout(
            $tenantId,
            $campaignPayMethod,
            $validated['campaign_id'] ?? null
        );
        $appliedCampaign = $campaignResolution['campaign'];
        $appliedRate = $campaignResolution['discount_rate'];
        $pointsMultiplier = ($posOptions['loyalty_campaign_active'] ?? '1') === '1'
            ? $campaignResolution['points_multiplier']
            : 1;

        $campaignDiscountFils = $appliedRate > 0
            ? (int) round($grossFils * $appliedRate / 100)
            : 0;

        $rawManualDisc = (float) ($validated['manual_discount'] ?? $validated['discount_total'] ?? 0);
        $manualDiscType = (string) ($validated['manual_discount_type'] ?? 'amount');
        $manualDiscountFils = $manualDiscType === 'percent'
            ? (int) round($grossFils * min(100.0, max(0.0, $rawManualDisc)) / 100)
            : Money::toFils(max(0.0, $rawManualDisc));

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

        $isTaxInclusive = ($posOptions['pos_tax_inclusive_default'] ?? '0') === '1';
        $terminalCode = trim((string) ($posOptions['terminal_code'] ?? 'POS-01')) ?: 'POS-01';
        $isSplit = $validated['payment_method'] === 'split';
        $postingMethod = $isSplit ? 'cash' : $validated['payment_method'];

        try {
            $invoiceId = $postingService->createInvoice($tenant, [
                'contact_id' => $contactId,
                'type' => 'sale',
                'payment_method' => $postingMethod,
                'date' => date('Y-m-d'),
                'is_tax_inclusive' => $isTaxInclusive,
                'discount_total' => Money::fromFils($totalDiscountFils),
                'items' => $preparedItems,
                'notes' => $validated['notes'] ?? 'فاتورة نقاط بيع كاشير سريعة (POS)',
            ]);

            $inv = DB::table('invoices')->where('id', $invoiceId)->first();
            $grandTotal = (float) ($inv->grand_total ?? 0);

            $splitCash = 0.0;
            $splitCard = 0.0;
            if ($isSplit) {
                $splitCash = Money::round(min(max(0.0, (float) ($validated['split_cash_amount'] ?? 0)), $grandTotal));
                $splitCard = Money::round(max(0.0, $grandTotal - $splitCash));

                // Reclassify card portion cleanly from Cash -> Bank so GL stays 0.000 balanced
                if ($splitCard >= 0.001) {
                    app(JournalService::class)->post(
                        $tenantId,
                        date('Y-m-d'),
                        'تسوية دفع مقسم (بطاقة) لفاتورة كاشير ' . ($inv->invoice_no ?? $invoiceId),
                        [
                            ['role' => 'bank', 'debit' => $splitCard, 'description' => 'حصة البطاقة في الدفع المقسم POS'],
                            ['role' => 'cash', 'credit' => $splitCard, 'description' => 'تحويل حصة البطاقة من الصندوق'],
                        ],
                        [
                            'source_type' => 'pos_split',
                            'source_id' => $invoiceId,
                            'posting_key' => "pos_split:{$invoiceId}",
                        ]
                    );
                }
            }

            $cashTendered = isset($validated['cash_tendered']) ? Money::round((float) $validated['cash_tendered']) : null;
            $cashRequired = $isSplit ? $splitCash : ($validated['payment_method'] === 'cash' ? $grandTotal : 0.0);
            $changeDue = ($cashTendered !== null && $cashRequired > 0)
                ? Money::round(max(0.0, $cashTendered - $cashRequired))
                : 0.0;

            $loyaltyActive = ($posOptions['loyalty_campaign_active'] ?? '1') === '1';
            $loyaltyPoints = ($inv && $loyaltyActive && $pointsMultiplier >= 1)
                ? (int) floor($grandTotal * $pointsMultiplier)
                : 0;

            $invoiceUpdate = [];
            if (Schema::hasColumn('invoices', 'source')) {
                $invoiceUpdate['source'] = 'pos';
            }
            if (Schema::hasColumn('invoices', 'pos_shift_id')) {
                $invoiceUpdate['pos_shift_id'] = $openShift ? (int) $openShift->id : null;
            }
            if ($isSplit && Schema::hasColumn('invoices', 'settlement_type')) {
                $invoiceUpdate['settlement_type'] = 'split';
            }
            if (Schema::hasColumn('invoices', 'custom_data')) {
                $meta = [
                    'source' => 'pos',
                    'pos_shift_id' => $openShift ? (int) $openShift->id : null,
                    'terminal' => $terminalCode,
                    'cashier_user_id' => $cashierUser ? (int) $cashierUser->id : null,
                    'cashier_name' => $cashierName,
                    'payment_mode' => $validated['payment_method'],
                    'split_cash_amount' => $isSplit ? $splitCash : ($validated['payment_method'] === 'cash' ? $grandTotal : 0.0),
                    'split_card_amount' => $isSplit ? $splitCard : ($validated['payment_method'] === 'card' ? $grandTotal : 0.0),
                    'cash_tendered' => $cashTendered,
                    'change_due' => $changeDue,
                    'table_id' => $table ? (int) $table->id : null,
                    'table_number' => $table->table_number ?? null,
                    'campaign_id' => $appliedCampaign ? (int) $appliedCampaign->id : null,
                    'campaign_title' => $appliedCampaign->title ?? null,
                    'campaign_discount_rate' => $appliedRate,
                    'campaign_discount_amount' => Money::fromFils($campaignDiscountFils),
                    'manual_discount_amount' => Money::fromFils($manualDiscountFils),
                    'points_multiplier' => $pointsMultiplier,
                    'loyalty_points_earned' => $loyaltyPoints,
                    'receipt_header_1' => $posOptions['print_header_1'] ?? null,
                    'receipt_header_2' => $posOptions['print_header_2'] ?? null,
                    'receipt_copies' => max(1, min(5, (int) ($posOptions['receipt_copies'] ?? 1))),
                ];
                $invoiceUpdate['custom_data'] = json_encode($meta, JSON_UNESCAPED_UNICODE);
            }

            if ($invoiceUpdate !== []) {
                DB::table('invoices')->where('tenant_id', $tenantId)->where('id', $invoiceId)->update($invoiceUpdate);
            }

            // Update active open shift cash/card totals immediately
            if ($inv && in_array($validated['payment_method'], ['cash', 'card', 'split'], true)) {
                $cashDelta = $isSplit ? $splitCash : ($validated['payment_method'] === 'cash' ? $grandTotal : 0.0);
                $cardDelta = $isSplit ? $splitCard : ($validated['payment_method'] === 'card' ? $grandTotal : 0.0);

                DB::transaction(function () use ($tenantId, $openShift, $cashDelta, $cardDelta): void {
                    $shiftRow = $openShift
                        ? DB::table('pos_shifts')->where('tenant_id', $tenantId)->where('id', $openShift->id)->where('status', 'open')->lockForUpdate()->first()
                        : DB::table('pos_shifts')->where('tenant_id', $tenantId)->where('status', 'open')->orderByDesc('id')->lockForUpdate()->first();

                    if ($shiftRow) {
                        $newCash = Money::round((float) $shiftRow->cash_sales + $cashDelta);
                        $newCard = Money::round((float) $shiftRow->card_sales + $cardDelta);
                        DB::table('pos_shifts')->where('id', $shiftRow->id)->update([
                            'cash_sales' => $newCash,
                            'card_sales' => $newCard,
                            'expected_cash' => Money::round((float) $shiftRow->opening_cash + $newCash),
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

            $autoPrint = ($posOptions['auto_print_after_pay'] ?? '1') === '1';
            $copies = max(1, min(5, (int) ($posOptions['receipt_copies'] ?? 1)));

            return redirect()->route('erp.pos')
                ->with('success', t('تم إصدار فاتورة الكاشير (:no) بمبلغ :total وترحيل المخزون والقيد بنجاح!', [
                    'no' => $inv->invoice_no ?? $invoiceId,
                    'total' => number_format($grandTotal, 3),
                ]))
                ->with('last_pos_invoice_id', $invoiceId)
                ->with('last_pos_auto_print', $autoPrint)
                ->with('last_pos_copies', $copies)
                ->with('last_pos_change_due', $changeDue);
        } catch (AccountingException $e) {
            return redirect()->route('erp.pos')->with('error', ErrorSanitizer::message($e));
        } catch (\Throwable $e) {
            return redirect()->route('erp.pos')->with('error', ErrorSanitizer::message($e, 'pos.checkout'));
        }
    }

    /**
     * Reverse / Void a POS invoice inline from POS or POS Reports (QA-057).
     * Posts mirror GL & stock reversal via PostingService, reverses any split reclassification GL,
     * and adjusts the open shift's cash/card/expected totals atomically.
     */
    public function reverseInvoice(Request $request, int $id, PostingService $postingService)
    {
        $validated = $request->validate([
            'reason' => 'required|string|min:3|max:500',
        ]);

        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $targetInv = DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->first();

        if (!$targetInv) {
            abort(404);
        }

        try {
            $postingService->reverseInvoice($id, $validated['reason'], $tenantId);

            // Reverse split payment Cash->Bank reclassification journal if present
            $splitJe = DB::table('journal_entries')
                ->where('tenant_id', $tenantId)
                ->where('source_posting_key', "pos_split:{$id}")
                ->where('status', 'posted')
                ->first();
            if ($splitJe) {
                app(JournalService::class)->reverse((int) $splitJe->id, $validated['reason'], date('Y-m-d'), true);
            }

            // Adjust linked open shift totals atomically
            if (Schema::hasTable('pos_shifts')) {
                $parts = $this->extractInvoicePaymentParts($targetInv);
                if ($parts['cash'] > 0 || $parts['card'] > 0) {
                    DB::transaction(function () use ($tenantId, $targetInv, $parts): void {
                        $shiftQuery = DB::table('pos_shifts')
                            ->where('tenant_id', $tenantId)
                            ->where('status', 'open');

                        if (Schema::hasColumn('invoices', 'pos_shift_id') && !empty($targetInv->pos_shift_id)) {
                            $shiftQuery->where('id', (int) $targetInv->pos_shift_id);
                        } else {
                            $shiftQuery->orderByDesc('id');
                        }

                        $openShift = $shiftQuery->lockForUpdate()->first();
                        if ($openShift) {
                            $belongsToShift = (!empty($targetInv->pos_shift_id) && (int) $targetInv->pos_shift_id === (int) $openShift->id)
                                || (!empty($targetInv->created_at) && (string) $targetInv->created_at >= (string) $openShift->opened_at);

                            if ($belongsToShift) {
                                $newCash = max(0.0, Money::round((float) $openShift->cash_sales - $parts['cash']));
                                $newCard = max(0.0, Money::round((float) $openShift->card_sales - $parts['card']));
                                DB::table('pos_shifts')->where('id', $openShift->id)->update([
                                    'cash_sales' => $newCash,
                                    'card_sales' => $newCard,
                                    'expected_cash' => Money::round((float) $openShift->opening_cash + $newCash),
                                    'updated_at' => now(),
                                ]);
                            }
                        }
                    });
                }
            }

            return back()->with('success', t('تم عكس وإلغاء فاتورة نقاط البيع (:no) وإرجاع المخزون وتحديث عهدة الوردية بنجاح.', [
                'no' => $targetInv->invoice_no ?? $id,
            ]));
        } catch (AccountingException $e) {
            return back()->with('error', ErrorSanitizer::message($e));
        } catch (\Throwable $e) {
            return back()->with('error', ErrorSanitizer::message($e, 'pos.reverse_invoice'));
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
        $tenantId = (int) ($tenant ? $tenant->id : 1);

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

    /**
     * Toggle a POS promotional campaign between active and expired/paused (QA-099).
     */
    public function toggleCampaign(int $id)
    {
        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $campaign = DB::table('pos_campaigns')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->first();

        if (!$campaign) {
            abort(404);
        }

        $today = date('Y-m-d');
        $currentlyActive = ($campaign->status === 'active')
            && (empty($campaign->end_date) || (string) $campaign->end_date >= $today);

        $update = [
            'status' => $currentlyActive ? 'expired' : 'active',
            'updated_at' => now(),
        ];

        // When re-activating an expired campaign whose end_date has passed, extend it by 30 days
        if (!$currentlyActive && !empty($campaign->end_date) && (string) $campaign->end_date < $today) {
            $update['end_date'] = date('Y-m-d', strtotime('+30 days'));
        }

        DB::table('pos_campaigns')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->update($update);

        return redirect()->route('erp.pos.campaigns')->with(
            'success',
            $currentlyActive
                ? t('تم إيقاف الحملة الترويجية بنجاح.')
                : t('تم إعادة تفعيل الحملة الترويجية بنجاح.')
        );
    }

    /**
     * Permanently delete a tenant-scoped POS promotional campaign (QA-099).
     */
    public function deleteCampaign(int $id)
    {
        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $deleted = DB::table('pos_campaigns')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->delete();

        if (!$deleted) {
            abort(404);
        }

        return redirect()->route('erp.pos.campaigns')->with('success', t('تم حذف الحملة الترويجية بنجاح.'));
    }

    public function shifts()
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant ? $tenant->id : 1);
        $shifts = DB::table('pos_shifts')->where('tenant_id', $tenantId)->orderBy('id', 'desc')->get();
        $currentShift = DB::table('pos_shifts')->where('tenant_id', $tenantId)->where('status', 'open')->orderByDesc('id')->first();

        return view('erp.pos_shifts', compact('tenant', 'shifts', 'currentShift'));
    }

    public function openShift(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant ? $tenant->id : 1);
        $userId = session('active_user_id', 1);
        $user = DB::table('users')->where('tenant_id', $tenantId)->where('id', $userId)->first()
            ?? DB::table('users')->where('id', $userId)->first();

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
        $tenantId = (int) ($tenant ? $tenant->id : 1);

        $validated = $request->validate([
            'actual_cash' => 'required|numeric|min:0',
            'notes' => 'nullable|string|max:500',
        ]);

        $shift = DB::table('pos_shifts')->where('tenant_id', $tenantId)->where('status', 'open')->orderByDesc('id')->first();
        if (!$shift) {
            return redirect()->route('erp.pos.shifts')->with('error', t('لا توجد وردية كاشير مفتوحة حالياً لإغلاقها.'));
        }

        // QA-055: Strictly sum POS invoices belonging to THIS shift (exclude B2B back-office invoices!)
        $invQuery = DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('type', 'sale')
            ->whereNull('reversed_at');
        $this->scopePosInvoices($invQuery, $shift);
        $shiftInvoices = $invQuery->get(['payment_method', 'grand_total', 'custom_data']);

        $shiftCashSales = 0.0;
        $shiftCardSales = 0.0;
        foreach ($shiftInvoices as $inv) {
            $parts = $this->extractInvoicePaymentParts($inv);
            $shiftCashSales += $parts['cash'];
            $shiftCardSales += $parts['card'];
        }

        $shiftCashSales = Money::round($shiftCashSales);
        $shiftCardSales = Money::round($shiftCardSales);
        $openingCash = (float) ($shift->opening_cash ?? 0);
        $expectedCash = Money::round($openingCash + $shiftCashSales);
        $actualCash = Money::round((float) $validated['actual_cash']);
        $diff = Money::round($actualCash - $expectedCash);

        DB::table('pos_shifts')->where('id', $shift->id)->update([
            'cash_sales' => $shiftCashSales,
            'card_sales' => $shiftCardSales,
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
        $posOptions = $this->loadPosOptions($tenantId);
        $customers = DB::table('contacts')
            ->where('tenant_id', $tenantId)
            ->whereIn('type', ['customer', 'both'])
            ->orderBy('name')
            ->get(['id', 'code', 'name']);

        return view('erp.pos_options', compact('tenant', 'posOptions', 'customers'));
    }

    public function storeOptions(Request $request)
    {
        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $existing = $this->loadPosOptions($tenantId);

        $incoming = collect($request->except(['_token', '_method']))
            ->map(fn ($v) => is_string($v) ? trim($v) : $v)
            ->all();

        // Normalize checkboxes so unchecked boxes persist cleanly as '0'
        foreach (['show_customer_search', 'show_discount_button', 'show_product_image', 'show_pending_bills'] as $chk) {
            if (array_key_exists($chk, $incoming)) {
                $incoming[$chk] = in_array((string) $incoming[$chk], ['1', 'on', 'true'], true) ? '1' : '0';
            }
        }

        $payload = array_merge($existing, $incoming);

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

        // QA-055: Filter strictly to POS invoices so B2B back-office invoices never pollute POS reports!
        $q = DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('type', 'sale')
            ->whereNull('reversed_at')
            ->whereDate('date', '>=', $from)
            ->whereDate('date', '<=', $to);
        $this->scopePosInvoices($q);

        if ($paymentMethod !== '' && $paymentMethod !== 'all') {
            if ($paymentMethod === 'card') {
                $q->where(function ($pm) {
                    $pm->where('payment_method', 'card')
                        ->orWhere('custom_data', 'like', '%"payment_mode":"split"%');
                });
            } elseif ($paymentMethod === 'cash') {
                $q->where(function ($pm) {
                    $pm->where('payment_method', 'cash')
                        ->orWhere('custom_data', 'like', '%"payment_mode":"split"%');
                });
            } else {
                $q->where('payment_method', $paymentMethod);
            }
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
        $shiftsById = $shifts->keyBy('id');

        $invoices = $invoices->map(function ($inv) use ($usersById, $auditCashiers, $shifts, $shiftsById) {
            $meta = [];
            if (!empty($inv->custom_data)) {
                $decoded = is_string($inv->custom_data) ? json_decode($inv->custom_data, true) : (array) $inv->custom_data;
                if (is_array($decoded)) {
                    $meta = $decoded;
                }
            }

            $matchedShift = !empty($inv->pos_shift_id) ? $shiftsById->get((int) $inv->pos_shift_id) : null;
            $invTime = (string) ($inv->created_at ?? '');
            if (!$matchedShift && $invTime !== '') {
                $matchedShift = $shifts->first(function ($s) use ($invTime) {
                    $afterOpen = !empty($s->opened_at) && $invTime >= (string) $s->opened_at;
                    $beforeClose = empty($s->closed_at) || $invTime <= (string) $s->closed_at;

                    return $afterOpen && $beforeClose;
                });
            }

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

            $parts = $this->extractInvoicePaymentParts($inv);
            $createdStr = (string) ($inv->created_at ?? '');
            $timePart = strlen($createdStr) >= 16 ? substr($createdStr, 11, 5) : '';

            $inv->pos_meta = $meta;
            $inv->is_pos = true;
            $inv->terminal_label = $meta['terminal'] ?? 'POS-01';
            $inv->cashier_display = $cashierName ?: t('كاشير نقطة البيع');
            $inv->table_label = $meta['table_number'] ?? null;
            $inv->campaign_label = $meta['campaign_title'] ?? null;
            $inv->loyalty_points = (int) ($meta['loyalty_points_earned'] ?? 0);
            $inv->payment_mode = (string) ($meta['payment_mode'] ?? $inv->payment_method ?? 'cash');
            $inv->cash_part = $parts['cash'];
            $inv->card_part = $parts['card'];
            $inv->other_part = $parts['other'];
            $inv->date_time_display = trim(($inv->date ?? date('Y-m-d')) . ($timePart !== '' ? (' ' . $timePart) : ''));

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
     * Build distinct database-backed analytical breakdowns for all 15 POS Hub report modes (QA-057).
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

        if ($reportType === 'transactions' && !empty($invoiceIds)) {
            $mode = 'transactions';
            $rows = DB::table('invoice_items as ii')
                ->join('invoices as inv', 'inv.id', '=', 'ii.invoice_id')
                ->leftJoin('products as p', 'p.id', '=', 'ii.product_id')
                ->where('inv.tenant_id', $tenantId)
                ->whereIn('ii.invoice_id', $invoiceIds)
                ->select(
                    'inv.invoice_no',
                    'inv.date',
                    'inv.created_at',
                    'inv.payment_method',
                    'ii.item_name',
                    DB::raw("COALESCE(p.code, '-') as code"),
                    'ii.quantity',
                    'ii.unit_price',
                    'ii.tax',
                    'ii.total'
                )
                ->orderByDesc('ii.id')
                ->limit(250)
                ->get();
        } elseif ($reportType === 'item_totals' && !empty($invoiceIds)) {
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
                ->orderByDesc('total_qty')
                ->get();
        } elseif ($reportType === 'sales_margins' && !empty($invoiceIds)) {
            $mode = 'margins';
            $rows = DB::table('invoice_items as ii')
                ->leftJoin('products as p', 'p.id', '=', 'ii.product_id')
                ->whereIn('ii.invoice_id', $invoiceIds)
                ->select(
                    'ii.item_name',
                    DB::raw("COALESCE(p.code, '-') as code"),
                    DB::raw('SUM(ii.quantity) as total_qty'),
                    DB::raw('SUM(ii.total - COALESCE(ii.tax, 0)) as net_sales'),
                    DB::raw('SUM(ii.quantity * COALESCE(p.cost_price, 0)) as total_cost')
                )
                ->groupBy('ii.item_name', 'p.code')
                ->orderByDesc('net_sales')
                ->get();
        } elseif ($reportType === 'stock_movements' && !empty($invoiceIds) && Schema::hasTable('stock_movements')) {
            $mode = 'stock_movements';
            $rows = DB::table('stock_movements as sm')
                ->leftJoin('products as p', 'p.id', '=', 'sm.product_id')
                ->where('sm.tenant_id', $tenantId)
                ->where('sm.source_type', 'invoice')
                ->whereIn('sm.source_id', $invoiceIds)
                ->select(
                    'sm.movement_date',
                    'sm.created_at',
                    'sm.warehouse',
                    'sm.quantity',
                    'sm.unit_cost',
                    'sm.total_cost',
                    'sm.balance_after',
                    'sm.notes',
                    DB::raw("COALESCE(p.code, '-') as code"),
                    DB::raw("COALESCE(p.name, '-') as product_name")
                )
                ->orderByDesc('sm.id')
                ->limit(250)
                ->get();
        } elseif ($reportType === 'invoice_times') {
            $mode = 'times';
            $rows = $invoices->groupBy(function ($inv) {
                $ts = (string) ($inv->created_at ?? '');
                return strlen($ts) >= 13 ? substr($ts, 11, 2) . ':00' : '00:00';
            })->map(fn ($grp, $hour) => (object) [
                'label' => $hour,
                'count' => $grp->count(),
                'cash_total' => Money::round((float) $grp->sum('cash_part')),
                'card_total' => Money::round((float) $grp->sum('card_part')),
                'total' => Money::round((float) $grp->sum('grand_total')),
            ])->sortBy('label')->values();
        } elseif ($reportType === 'pending_tables') {
            $mode = 'tables';
            $rows = DB::table('pos_tables')
                ->where('tenant_id', $tenantId)
                ->whereIn('status', ['occupied', 'reserved'])
                ->orderBy('table_number')
                ->get();
        } elseif ($reportType === 'cash_drawer') {
            $mode = 'shifts';
            $rows = $shifts->take(25)->values();
        } elseif ($reportType === 'drawer_openings') {
            $mode = 'drawer_openings';
            $rows = $shifts->map(fn ($s) => (object) [
                'shift_no' => $s->shift_no,
                'cashier_name' => $s->cashier_name,
                'opened_at' => $s->opened_at,
                'closed_at' => $s->closed_at,
                'opening_cash' => (float) $s->opening_cash,
                'status' => $s->status,
                'notes' => $s->notes,
            ])->take(30)->values();
        } elseif ($reportType === 'cashbox_statement') {
            $mode = 'cashbox';
            $running = 0.0;
            $rows = $invoices->sortBy('id')->map(function ($inv) use (&$running) {
                $inflow = Money::round((float) $inv->cash_part + (float) $inv->card_part);
                $running = Money::round($running + $inflow);
                return (object) [
                    'invoice_no' => $inv->invoice_no,
                    'date_time' => $inv->date_time_display,
                    'cashier' => $inv->cashier_display,
                    'cash_in' => (float) $inv->cash_part,
                    'card_in' => (float) $inv->card_part,
                    'running_balance' => $running,
                ];
            })->reverse()->values();
        } elseif ($reportType === 'staff_times') {
            $mode = 'staff';
            $rows = $invoices->groupBy('cashier_display')->map(fn ($grp, $name) => (object) [
                'cashier' => $name,
                'count' => $grp->count(),
                'first_sale' => (string) ($grp->min('created_at') ?? '—'),
                'last_sale' => (string) ($grp->max('created_at') ?? '—'),
                'cash_total' => Money::round((float) $grp->sum('cash_part')),
                'card_total' => Money::round((float) $grp->sum('card_part')),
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
        } elseif ($reportType === 'points_earned') {
            $mode = 'campaigns';
            $byCampaign = $invoices->groupBy(fn ($inv) => (int) ($inv->pos_meta['campaign_id'] ?? 0));
            $rows = DB::table('pos_campaigns')
                ->where('tenant_id', $tenantId)
                ->orderByDesc('id')
                ->get()
                ->map(function ($c) use ($byCampaign) {
                    $grp = $byCampaign->get((int) $c->id, collect());
                    $c->period_invoices = $grp->count();
                    $c->period_points = (int) $grp->sum('loyalty_points');
                    $c->period_discount = Money::round((float) $grp->sum('discount_total'));
                    return $c;
                });
        } elseif ($reportType === 'points_redeemed') {
            $mode = 'discounts';
            $rows = $invoices->filter(fn ($inv) => (float) ($inv->discount_total ?? 0) > 0 || !empty($inv->campaign_label))
                ->map(fn ($inv) => (object) [
                    'invoice_no' => $inv->invoice_no,
                    'date_time' => $inv->date_time_display,
                    'contact_name' => $inv->contact_name,
                    'campaign_label' => $inv->campaign_label ?: t('خصم يدوي'),
                    'discount_total' => (float) $inv->discount_total,
                    'loyalty_points' => (int) $inv->loyalty_points,
                    'grand_total' => (float) $inv->grand_total,
                ])->values();
        }

        return [
            'title' => $title,
            'mode' => $mode,
            'rows' => $rows,
            'cash_total' => Money::round((float) $invoices->sum('cash_part')),
            'card_total' => Money::round((float) $invoices->sum('card_part')),
            'credit_total' => Money::round((float) $invoices->sum('other_part')),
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

        // QA-055: Strictly filter Z-Report invoices to POS invoices in this shift
        $invQuery = DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('type', 'sale')
            ->whereNull('reversed_at');
        $this->scopePosInvoices($invQuery, $shift);
        $shiftInvoices = $invQuery->get();

        $cashCount = 0;
        $cardCount = 0;
        $otherCount = 0;
        $otherSales = 0.0;
        foreach ($shiftInvoices as $inv) {
            $parts = $this->extractInvoicePaymentParts($inv);
            if ($parts['cash'] > 0) {
                $cashCount++;
            }
            if ($parts['card'] > 0) {
                $cardCount++;
            }
            if ($parts['other'] > 0) {
                $otherCount++;
                $otherSales += $parts['other'];
            }
        }

        $shiftMetrics = [
            'invoice_count' => $shiftInvoices->count(),
            'subtotal' => Money::round((float) $shiftInvoices->sum('subtotal')),
            'tax_total' => Money::round((float) $shiftInvoices->sum('tax_total')),
            'discount_total' => Money::round((float) $shiftInvoices->sum('discount_total')),
            'grand_total' => Money::round((float) $shiftInvoices->sum('grand_total')),
            'cash_count' => $cashCount,
            'card_count' => $cardCount,
            'other_count' => $otherCount,
            'other_sales' => Money::round($otherSales),
            'total_sales' => Money::round((float) $shift->cash_sales + (float) $shift->card_sales + $otherSales),
        ];

        return view('erp.pos.z_report', compact('tenant', 'shift', 'shiftMetrics'));
    }
}
