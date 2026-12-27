@extends('layouts.app')

@section('title', t('شاشة الكاشير السريعة الاحترافية | POS'))

@section('content')
@php
    $isEn = app()->getLocale() === 'en';
    $currency = $tenant->currency ?? 'JOD';
    $isRestaurant = ($tenant->industry_profile ?? '') === 'restaurant';
    $opts = $posOptions ?? [];
    $isTaxInclusive = ($opts['pos_tax_inclusive_default'] ?? '0') === '1';
    $allowNoShift = ($opts['allow_checkout_without_shift'] ?? '0') === '1';
    $canCheckoutShift = !empty($currentShift) || $allowNoShift;
    $showCustomerSearch = ($opts['show_customer_search'] ?? '1') === '1';
    $showDiscount = ($opts['show_discount_button'] ?? '1') === '1';
    $showPending = ($opts['show_pending_bills'] ?? '1') === '1';
    $defaultCustomerId = (string) ($opts['default_customer_id'] ?? '');
    $itemsPerRow = max(2, min(6, (int) ($opts['items_per_row'] ?? 4)));
    $gridColsClass = match ($itemsPerRow) {
        2 => 'grid-cols-2',
        3 => 'grid-cols-2 sm:grid-cols-3',
        5 => 'grid-cols-2 sm:grid-cols-3 md:grid-cols-5',
        6 => 'grid-cols-2 sm:grid-cols-3 md:grid-cols-6',
        default => 'grid-cols-2 sm:grid-cols-3 md:grid-cols-4',
    };
    $defaultTaxRate = (float) ($tenant->tax_rate ?? 16);
    $posTaxDisplay = rtrim(rtrim(number_format($defaultTaxRate, 2, '.', ''), '0'), '.');
    $todayStr = date('Y-m-d');
    $soonStr = date('Y-m-d', strtotime('+30 days'));

    $campaignsPayload = ($activeCampaigns ?? collect())->map(fn ($c) => [
        'id' => (int) $c->id,
        'title' => (string) $c->title,
        'type' => (string) $c->type,
        'discount_rate' => (float) ($c->discount_rate ?? 0),
        'points_multiplier' => max(1, (int) ($c->points_multiplier ?? 1)),
    ])->values();
@endphp
<style>
    body.pos-focus-mode header,
    body.pos-focus-mode nav.sticky {
        display: none !important;
    }
    body.pos-focus-mode main {
        max-width: 100% !important;
        padding-top: 0.5rem !important;
    }
</style>
<div class="space-y-3 min-w-0 max-w-full" dir="{{ $isEn ? 'ltr' : 'rtl' }}">
    <!-- Top POS Navigation & Terminal Focus Bar -->
    <div class="bg-white border border-gray-200 rounded-xl p-2.5 shadow-sm flex flex-wrap items-center justify-between gap-2 no-print">
        <div class="flex flex-wrap items-center gap-1.5 text-xs font-bold">
            <a href="{{ route('erp.products') }}" class="px-3 py-1.5 rounded-lg bg-[#1F2E4A]/10 hover:bg-[#1F2E4A]/20 text-[#1F2E4A] transition">{{ t('الأصناف والباركود') }}</a>
            @if($isRestaurant)
                <a href="{{ route('erp.pos.tables') }}" class="px-3 py-1.5 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-900 border border-amber-200 transition">{{ t('الطاولات والصالات') }}</a>
            @endif
            <a href="{{ route('erp.pos.reports') }}" class="px-3 py-1.5 rounded-lg bg-blue-50 hover:bg-blue-100 text-blue-800 border border-blue-200 transition">{{ t('سجل فواتير والمبيعات (POS)') }}</a>
            <a href="{{ route('erp.pos.shifts') }}" class="px-3 py-1.5 rounded-lg bg-gray-100 hover:bg-gray-200 text-gray-800 transition">{{ t('ورديات الكاشير') }}</a>
            <a href="{{ route('erp.pos.campaigns') }}" class="px-3 py-1.5 rounded-lg bg-gray-100 hover:bg-gray-200 text-gray-800 transition">{{ t('الحملات والخصومات') }}</a>
            <a href="{{ route('erp.pos.options') }}" class="px-3 py-1.5 rounded-lg bg-gray-100 hover:bg-gray-200 text-gray-800 transition">{{ t('إعدادات POS') }}</a>
        </div>
        <div class="flex flex-wrap items-center gap-1.5 text-xs font-bold">
            <button type="button" onclick="document.getElementById('recentSalesModal').classList.remove('hidden')" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-[#1F2E4A] border transition inline-flex items-center gap-1">
                <i class="bi bi-clock-history"></i> {{ t('فواتير الوردية / مرتجع') }}
            </button>
            <button type="button" onclick="togglePosFocusMode()" id="btnPosFocus" class="px-3 py-1.5 rounded-lg bg-[#1F2E4A] hover:bg-[#343A40] text-white transition inline-flex items-center gap-1" title="{{ t('وضع ملء الشاشة للأجهزة اللوحية 1024px') }}">
                <i class="bi bi-arrows-fullscreen"></i> <span id="posFocusLabel">{{ t('ملء الشاشة') }}</span>
            </button>
        </div>
    </div>

    <!-- Real Shift-Closed Guard Banner (NEVER shows "Active Shift" when closed — QA-056) -->
    @if(empty($currentShift))
    <div class="bg-rose-50 border-2 border-rose-300 rounded-xl p-3 flex flex-wrap items-center justify-between gap-2 no-print">
        <div class="flex items-center gap-2 text-xs text-rose-900">
            <i class="bi bi-exclamation-octagon-fill text-rose-600 text-base"></i>
            <div>
                <span class="font-black">{{ t('الوردية مغلقة — افتح وردية كاشير أولاً') }}</span>
                <span class="text-rose-700 ms-1">
                    {{ $allowNoShift ? t('(البيع بدون وردية مفعّل في الإعدادات — لن تُربط الفاتورة بوردية)') : t('(أزرار الدفع معطّلة لحين فتح وردية كاشير لضمان مطابقة الصندوق)') }}
                </span>
            </div>
        </div>
        <a href="{{ route('erp.pos.shifts') }}" class="px-4 py-1.5 bg-rose-700 hover:bg-rose-800 text-white rounded-lg text-xs font-bold shadow-sm transition inline-flex items-center gap-1">
            <i class="bi bi-play-circle"></i> {{ t('فتح وردية الآن') }}
        </a>
    </div>
    @endif

    @if(!empty($activeTable))
    <div class="bg-amber-50 border border-amber-300 rounded-xl p-3 flex flex-wrap items-center justify-between gap-2 no-print">
        <div class="flex flex-wrap items-center gap-2 text-xs">
            <span class="px-2 py-0.5 rounded-full bg-amber-600 text-white font-bold">{{ t('طلب طاولة نشط') }}</span>
            <span class="font-black text-amber-950 font-mono">{{ $activeTable->table_number }}</span>
            <span class="text-amber-800 font-semibold">· {{ $activeTable->section }} ({{ t('السعة:') }} {{ $activeTable->capacity }})</span>
            <span class="text-[11px] text-amber-700">— {{ t('سيتم تحرير الطاولة إلى متاحة تلقائياً عند إتمام الدفع') }}</span>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('erp.pos.tables') }}" class="px-3 py-1 bg-white hover:bg-amber-100 text-amber-900 border border-amber-300 rounded-lg text-[11px] font-bold transition">
                {{ t('خريطة الطاولات') }}
            </a>
            <a href="{{ route('erp.pos') }}" class="px-3 py-1 bg-amber-200/60 hover:bg-amber-200 text-amber-950 rounded-lg text-[11px] font-bold transition">
                {{ t('إلغاء ربط الطاولة') }}
            </a>
        </div>
    </div>
    @endif

    <!-- Silent Hidden Iframe Thermal Auto-Print + Manual Reprint Banner (QA-028: ZERO popup window.open!) -->
    @if(session('last_pos_invoice_id'))
    @php
        $thermalPrintUrl = route('erp.invoices.print', ['id' => session('last_pos_invoice_id'), 'format' => 'thermal', 'autoprint' => 1]);
        $thermalViewUrl = route('erp.invoices.print', ['id' => session('last_pos_invoice_id'), 'format' => 'thermal']);
        $lastChangeDue = (float) session('last_pos_change_due', 0);
    @endphp
    <div class="bg-emerald-50 border border-emerald-200 rounded-xl p-3 flex flex-wrap items-center justify-between gap-2 no-print">
        <div class="flex flex-wrap items-center gap-3 text-xs">
            <span class="font-bold text-emerald-900 inline-flex items-center gap-1.5">
                <i class="bi bi-receipt-cutoff text-emerald-700"></i>
                {{ t('الإيصال الحراري جاهز (80mm)') }}
            </span>
            @if($lastChangeDue > 0)
                <span class="px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-900 font-mono font-black">
                    {{ t('الباقي للعميل:') }} {{ number_format($lastChangeDue, 3) }} {{ $currency }}
                </span>
            @endif
        </div>
        <div class="flex items-center gap-2">
            <button type="button" onclick="printPosThermalSilent(@js($thermalPrintUrl))" class="px-4 py-1.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-lg text-xs font-bold shadow-sm transition inline-flex items-center gap-1">
                <i class="bi bi-printer"></i> {{ t('إعادة طباعة الإيصال (80mm)') }}
            </button>
            <a href="{{ $thermalViewUrl }}" target="_blank" class="px-3 py-1.5 bg-white hover:bg-gray-100 text-[#1F2E4A] border border-gray-300 rounded-lg text-xs font-bold transition">
                {{ t('معاينة') }}
            </a>
        </div>
    </div>
    @if(session('last_pos_auto_print', true))
        <iframe id="posSilentPrintFrame" src="{{ $thermalPrintUrl }}" class="hidden" title="POS Thermal Print"></iframe>
    @else
        <iframe id="posSilentPrintFrame" src="about:blank" class="hidden" title="POS Thermal Print"></iframe>
    @endif
    @else
        <iframe id="posSilentPrintFrame" src="about:blank" class="hidden" title="POS Thermal Print"></iframe>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
        <!-- Left Section: Scanner, Live Name/SKU Search, Categories & Visual Grid (7 Cols) -->
        <div class="lg:col-span-7 xl:col-span-8 space-y-3 min-w-0">
            <!-- High-Speed Barcode Scanner + Live Grid Search Bar -->
            <div class="bg-white p-3 rounded-xl border border-gray-200 shadow-sm space-y-2.5">
                <div class="flex flex-wrap justify-between items-center gap-2 text-xs">
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="w-2.5 h-2.5 rounded-full bg-emerald-500 animate-pulse shrink-0"></span>
                        <span class="font-bold text-[#1F2E4A] truncate">{{ t('قارئ الباركود السريع والبحث الفوري (HID / Pharmacy / Retail)') }}</span>
                    </div>
                    <div class="flex flex-wrap gap-1.5">
                        <button type="button" onclick="openCameraScannerModal()" class="px-2.5 py-1 bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold rounded-lg text-[11px] border transition inline-flex items-center gap-1">
                            <i class="bi bi-camera"></i> {{ t('كاميرا') }}
                        </button>
                        <button type="button" onclick="document.getElementById('testQrModal').classList.remove('hidden')" class="px-2.5 py-1 bg-blue-50 hover:bg-blue-100 text-[#1F2E4A] font-bold rounded-lg text-[11px] border border-blue-200 transition">
                            {{ t('أكواد للتجربة') }}
                        </button>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-12 gap-2 items-center">
                    <div class="sm:col-span-5 min-w-0">
                        <input
                            type="text"
                            id="barcodeInput"
                            autofocus
                            placeholder="{{ t('امسح الباركود (Enter للإضافة الفورية)...') }}"
                            class="w-full px-3 py-2 text-xs bg-gray-50 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-[#1F2E4A] font-mono font-bold"
                        >
                    </div>
                    <div class="sm:col-span-4 min-w-0">
                        <input
                            type="text"
                            id="posGridSearch"
                            oninput="filterProducts()"
                            placeholder="{{ t('بحث حي بالاسم أو الكود أو الماركة...') }}"
                            class="w-full px-3 py-2 text-xs bg-white border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-[#1F2E4A]"
                        >
                    </div>
                    <div class="sm:col-span-3 min-w-0">
                        @php
                            $productCategories = $products->pluck('category')->filter(fn ($c) => is_string($c) && trim($c) !== '')->unique()->sort()->values();
                        @endphp
                        <select id="categoryFilter" onchange="filterProducts()" class="w-full text-xs p-2 border rounded-lg bg-gray-50 font-semibold">
                            <option value="all">{{ t('جميع الأقسام') }}</option>
                            @foreach($productCategories as $cat)
                                <option value="{{ $cat }}">{{ $cat }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>

            <!-- Products Visual Grid (with EN name, per-item VAT badge & Expiry Warning Badge — QA-056, QA-117) -->
            <div class="grid {{ $gridColsClass }} gap-2.5" id="productsGrid">
                @foreach($products as $p)
                @php
                    $cardName = ($isEn && !empty($p->name_en)) ? $p->name_en : $p->name;
                    $itemExempt = !empty($p->is_tax_exempt);
                    $itemTax = $itemExempt ? 0.0 : (isset($p->tax_rate) && $p->tax_rate !== null ? (float) $p->tax_rate : $defaultTaxRate);
                    $expDate = !empty($p->expiry_date) ? (string) $p->expiry_date : null;
                    $isExpired = $expDate !== null && $expDate < $todayStr;
                    $isNearExpiry = !$isExpired && $expDate !== null && $expDate <= $soonStr;
                    $cardPayload = [
                        'id' => (int) $p->id,
                        'code' => (string) ($p->code ?? ''),
                        'name' => (string) $cardName,
                        'sale_price' => (float) $p->sale_price,
                        'unit' => (string) ($p->unit ?? t('قطعة')),
                        'quantity' => (float) $p->quantity,
                        'tax_rate' => $itemTax,
                        'is_tax_exempt' => $itemExempt,
                        'expiry_date' => $expDate,
                    ];
                @endphp
                <button
                    type="button"
                    onclick="addToCart({{ json_encode($cardPayload) }})"
                    data-category="{{ $p->category }}"
                    data-search="{{ strtolower(trim(($p->code ?? '') . ' ' . ($p->barcode ?? '') . ' ' . ($p->name ?? '') . ' ' . ($p->name_en ?? '') . ' ' . ($p->brand ?? ''))) }}"
                    class="product-card bg-white p-2.5 rounded-xl border {{ $isExpired ? 'border-rose-300 bg-rose-50/30' : ($isNearExpiry ? 'border-amber-300' : 'border-gray-200') }} hover:border-[#1F2E4A] text-start shadow-sm hover:shadow transition flex flex-col justify-between min-h-[118px] min-w-0 overflow-hidden group"
                >
                    <div class="min-w-0 w-full space-y-1">
                        <div class="flex items-center justify-between gap-1">
                            <span class="text-[10px] text-gray-400 font-mono truncate">{{ $p->code }}</span>
                            @if($itemExempt || abs($itemTax - $defaultTaxRate) >= 0.01)
                                <span class="px-1.5 py-0.2 rounded text-[9px] font-mono font-bold {{ $itemTax == 0 ? 'bg-emerald-100 text-emerald-800' : 'bg-blue-100 text-blue-800' }}">
                                    {{ $itemTax == 0 ? t('معفى 0%') : (rtrim(rtrim(number_format($itemTax, 2, '.', ''), '0'), '.') . '%') }}
                                </span>
                            @endif
                        </div>
                        <h4 class="text-xs font-bold text-gray-800 line-clamp-2 group-hover:text-[#1F2E4A] break-words">
                            {{ $cardName }}
                        </h4>
                        @if($isExpired)
                            <span class="inline-block px-1.5 py-0.2 rounded bg-rose-600 text-white text-[9px] font-bold">
                                {{ t('منتهي الصلاحية:') }} {{ $expDate }}
                            </span>
                        @elseif($isNearExpiry)
                            <span class="inline-block px-1.5 py-0.2 rounded bg-amber-100 text-amber-900 border border-amber-300 text-[9px] font-bold">
                                {{ t('قرب انتهاء:') }} {{ $expDate }}
                            </span>
                        @endif
                    </div>
                    <div class="flex flex-wrap justify-between items-baseline gap-1 pt-2 border-t border-gray-100 w-full">
                        <span class="text-[10px] {{ (float) $p->quantity <= (float) ($p->min_quantity ?? 0) ? 'text-amber-600' : 'text-gray-400' }} font-bold">
                            {{ t('مخزون:') }} {{ rtrim(rtrim(number_format((float) $p->quantity, 3, '.', ''), '0'), '.') }}
                        </span>
                        <span class="text-xs font-black text-[#1F2E4A] font-mono">
                            {{ number_format((float) $p->sale_price, 3) }} {{ $currency }}
                        </span>
                    </div>
                </button>
                @endforeach
            </div>
        </div>

        <!-- Right Section: Interactive Multi-Industry Cashier Terminal (5 Cols) -->
        <div class="lg:col-span-5 xl:col-span-4 bg-white rounded-xl border border-gray-200 shadow-sm flex flex-col min-h-[540px] justify-between min-w-0">
            <!-- Terminal Top Bar -->
            <div class="p-3 border-b border-gray-100 flex justify-between items-center gap-2 bg-[#CED4DA] rounded-t-xl">
                <div class="min-w-0">
                    <h3 class="text-xs font-bold text-[#1F2E4A] truncate">
                        {{ $opts['terminal_name'] ?? t('فاتورة كاشير نقطة البيع') }}
                        <span class="font-mono text-[10px] text-gray-600">({{ $opts['terminal_code'] ?? 'POS-01' }})</span>
                    </h3>
                    <p class="text-[10px] font-semibold truncate {{ !empty($currentShift) ? 'text-emerald-800' : 'text-rose-700 font-black' }}">
                        {{ !empty($currentShift) ? $currentShift->shift_no : t('الوردية مغلقة') }} • {{ t('الكاشير:') }} {{ $currentUser->name ?? t('كاشير نقطة البيع') }}
                    </p>
                </div>
                <button type="button" onclick="clearCart()" class="text-xs text-rose-700 hover:underline font-bold shrink-0" title="F8">
                    {{ t('تفريغ (F8)') }}
                </button>
            </div>

            <!-- Customer / Insurance Selector & Active Campaign -->
            <div class="px-3 py-2 bg-slate-50 border-b border-gray-200 space-y-2 text-[11px]">
                @if($showCustomerSearch)
                <div class="flex items-center gap-1.5">
                    <label for="posCustomerSelect" class="font-bold text-gray-700 shrink-0">{{ t('العميل / التأمين:') }}</label>
                    <select id="posCustomerSelect" class="flex-1 min-w-0 p-1.5 border border-gray-300 rounded-lg bg-white font-semibold text-[11px]">
                        <option value="">{{ t('عميل نقدي سريع (Walk-In)') }}</option>
                        @foreach(($customers ?? collect()) as $cust)
                            <option value="{{ $cust->id }}" @selected($defaultCustomerId !== '' && $defaultCustomerId === (string) $cust->id)>
                                {{ $cust->name }}{{ !empty($cust->phone) && $cust->phone !== '-' ? (' · ' . $cust->phone) : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>
                @endif

                @if($campaignsPayload->isNotEmpty())
                <div class="space-y-1 pt-1 border-t border-gray-200">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-bold text-emerald-900">{{ t('حملة POS النشطة:') }}</span>
                        <span id="loyaltyPointsBadge" class="hidden px-2 py-0.5 rounded-full bg-amber-100 text-amber-900 font-bold font-mono text-[10px]"></span>
                    </div>
                    <select id="campaignSelect" onchange="renderCart()" class="w-full text-[11px] p-1.5 border border-emerald-300 rounded-lg bg-white font-bold text-gray-800">
                        <option value="auto">{{ t('تطبيق تلقائي لأفضل حملة نشطة') }}</option>
                        @foreach($campaignsPayload as $camp)
                            <option value="{{ $camp['id'] }}">
                                {{ $camp['title'] }}
                                @if($camp['discount_rate'] > 0) (-{{ rtrim(rtrim(number_format($camp['discount_rate'], 2, '.', ''), '0'), '.') }}%) @endif
                                @if($camp['points_multiplier'] > 1) · {{ $camp['points_multiplier'] }}X @endif
                                @if($camp['type'] === 'cards_prices') ({{ t('بطاقات') }}) @endif
                            </option>
                        @endforeach
                        <option value="none">{{ t('بدون حملة') }}</option>
                    </select>
                </div>
                @endif
            </div>

            <!-- Cart Items Dynamic Container (Supports Decimal Qty step="0.001" & Per-Item Discount) -->
            <div id="cartItemsList" class="p-2.5 overflow-y-auto flex-1 space-y-2 min-h-[170px] max-h-[300px]">
                <div id="emptyCartNotice" class="h-full flex flex-col items-center justify-center text-gray-400 text-center py-10">
                    <p class="text-xs font-bold">{{ t('سلة الكاشير فارغة') }}</p>
                    <p class="text-[11px] text-gray-400 mt-1">{{ t('امسح باركود أو اضغط على صنف لإضافته فوراً') }}</p>
                </div>
            </div>

            <!-- Terminal Payment Mode, Manual Discount, Cash Tendered & Checkout -->
            <div class="p-3 bg-[#E9ECEF] border-t border-gray-200 space-y-2.5 rounded-b-xl">
                <!-- Payment Method Preview Switcher (Syncs cards_prices preview with actual checkout total — QA-056) -->
                <div class="grid grid-cols-4 gap-1 text-[10px] font-bold">
                    <button type="button" id="pmTabCash" onclick="setPaymentPreviewMode('cash')" class="py-1.5 rounded-lg bg-[#1F2E4A] text-white transition">{{ t('نقدي') }}</button>
                    <button type="button" id="pmTabCard" onclick="setPaymentPreviewMode('card')" class="py-1.5 rounded-lg bg-white text-gray-700 border hover:bg-gray-100 transition">{{ t('بطاقة') }}</button>
                    <button type="button" id="pmTabSplit" onclick="setPaymentPreviewMode('split')" class="py-1.5 rounded-lg bg-white text-gray-700 border hover:bg-gray-100 transition">{{ t('مقسّم') }}</button>
                    <button type="button" id="pmTabCredit" onclick="setPaymentPreviewMode('credit')" class="py-1.5 rounded-lg bg-white text-gray-700 border hover:bg-gray-100 transition">{{ t('ذمم') }}</button>
                </div>

                <!-- Manual Cart Discount Control -->
                @if($showDiscount)
                <div class="flex items-center gap-1.5 text-[11px]">
                    <span class="font-bold text-gray-700 shrink-0">{{ t('خصم إضافي:') }}</span>
                    <input type="number" step="0.001" min="0" id="manualDiscountInput" value="0" oninput="renderCart()" class="w-20 px-2 py-1 border rounded bg-white font-mono text-center font-bold">
                    <select id="manualDiscountType" onchange="renderCart()" class="px-2 py-1 border rounded bg-white font-bold text-[11px]">
                        @if(($opts['pos_discount_type'] ?? 'value_or_pct') !== 'pct_only')
                            <option value="amount">{{ $currency }}</option>
                        @endif
                        @if(($opts['pos_discount_type'] ?? 'value_or_pct') !== 'value_only')
                            <option value="percent">%</option>
                        @endif
                    </select>
                    <span class="text-[10px] text-gray-500 ms-auto">{{ $isTaxInclusive ? t('شامل الضريبة') : t('غير شامل') }}</span>
                </div>
                @endif

                <!-- Totals Breakdown -->
                <div class="space-y-1 text-xs bg-white/80 p-2 rounded-lg border border-gray-300/70">
                    <div id="discountRow" class="hidden flex justify-between text-rose-700 font-bold">
                        <span id="discountLabel">{{ t('إجمالي الخصم:') }}</span>
                        <span id="discountDisplay" class="font-mono">-0.000 {{ $currency }}</span>
                    </div>
                    <div class="flex justify-between text-gray-700">
                        <span>{{ t('المجموع الصافي:') }}</span>
                        <span id="subtotalDisplay" class="font-mono font-bold">0.000 {{ $currency }}</span>
                    </div>
                    <div class="flex justify-between text-gray-700">
                        <span>{{ t('ضريبة المبيعات') }} ({{ $posTaxDisplay }}%):</span>
                        <span id="taxDisplay" class="font-mono font-bold">0.000 {{ $currency }}</span>
                    </div>
                    <div class="flex justify-between text-base font-black text-[#1F2E4A] pt-1.5 border-t border-gray-300">
                        <span>{{ t('المبلغ المستحق:') }}</span>
                        <span id="grandTotalDisplay" class="font-mono">0.000 {{ $currency }}</span>
                    </div>
                </div>

                <!-- Cash Tendered & Live Change Due Calculator (QA-056) -->
                <div id="cashTenderedBox" class="p-2 bg-white rounded-lg border border-gray-300/80 space-y-1.5 text-[11px]">
                    <div class="flex items-center justify-between gap-2">
                        <label for="cashTenderedInput" class="font-bold text-gray-700 shrink-0">{{ t('المبلغ المستلم (كاش):') }}</label>
                        <input type="number" step="0.001" min="0" id="cashTenderedInput" placeholder="0.000" oninput="updateChangeDue()" class="w-28 px-2 py-1 border rounded font-mono font-black text-end text-[#1F2E4A]">
                    </div>
                    <div class="flex flex-wrap gap-1">
                        <button type="button" onclick="setExactTender()" class="px-2 py-0.5 bg-slate-100 hover:bg-slate-200 rounded font-bold text-[10px]">{{ t('مطابق') }}</button>
                        <button type="button" onclick="setTenderAmount(5)" class="px-2 py-0.5 bg-slate-100 hover:bg-slate-200 rounded font-mono font-bold text-[10px]">5</button>
                        <button type="button" onclick="setTenderAmount(10)" class="px-2 py-0.5 bg-slate-100 hover:bg-slate-200 rounded font-mono font-bold text-[10px]">10</button>
                        <button type="button" onclick="setTenderAmount(20)" class="px-2 py-0.5 bg-slate-100 hover:bg-slate-200 rounded font-mono font-bold text-[10px]">20</button>
                        <button type="button" onclick="setTenderAmount(50)" class="px-2 py-0.5 bg-slate-100 hover:bg-slate-200 rounded font-mono font-bold text-[10px]">50</button>
                        <span class="ms-auto font-bold text-emerald-700">{{ t('الباقي:') }} <strong id="changeDueDisplay" class="font-mono">0.000</strong> {{ $currency }}</span>
                    </div>
                </div>

                <!-- Split Payment (Cash + Card) Panel (QA-056) -->
                <div id="splitPaymentBox" class="hidden p-2 bg-blue-50/70 rounded-lg border border-blue-200 space-y-1.5 text-[11px]">
                    <div class="font-black text-[#1F2E4A]">{{ t('توزيع الدفع المقسم (نقدي + بطاقة):') }}</div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-[10px] font-bold text-gray-600 mb-0.5">{{ t('جزء النقد (كاش)') }}</label>
                            <input type="number" step="0.001" min="0" id="splitCashInput" value="0.000" oninput="syncSplitCardFromCash()" class="w-full px-2 py-1 border rounded bg-white font-mono font-bold text-center">
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-gray-600 mb-0.5">{{ t('جزء البطاقة (فيزا)') }}</label>
                            <input type="number" step="0.001" min="0" id="splitCardInput" value="0.000" readonly class="w-full px-2 py-1 border rounded bg-gray-100 font-mono font-bold text-center text-blue-800">
                        </div>
                    </div>
                </div>

                <!-- Form to Submit to Dedicated Tenant-Safe POS Checkout -->
                <form id="posCheckoutForm" action="{{ route('erp.pos.checkout') }}" method="POST">
                    @csrf
                    @if(!empty($activeTable))
                        <input type="hidden" name="table_id" value="{{ (int) $activeTable->id }}">
                    @elseif(request()->query('table_id'))
                        <input type="hidden" name="table_id" value="{{ (int) request()->query('table_id') }}">
                    @endif
                    <input type="hidden" id="formPaymentMethod" name="payment_method" value="cash">
                    <input type="hidden" id="formCustomerId" name="customer_id" value="{{ $defaultCustomerId }}">
                    <input type="hidden" id="formCampaignId" name="campaign_id" value="auto">
                    <input type="hidden" id="formManualDiscount" name="manual_discount" value="0">
                    <input type="hidden" id="formManualDiscountType" name="manual_discount_type" value="amount">
                    <input type="hidden" id="formCashTendered" name="cash_tendered" value="">
                    <input type="hidden" id="formSplitCash" name="split_cash_amount" value="0">
                    <input type="hidden" id="formSplitCard" name="split_card_amount" value="0">
                    <input type="hidden" id="formSubtotal" name="subtotal" value="0">
                    <input type="hidden" id="formTaxTotal" name="tax_total" value="0">
                    <input type="hidden" id="formGrandTotal" name="grand_total" value="0">
                    <input type="hidden" name="notes" value="{{ !empty($activeTable) ? ('POS - ' . $activeTable->table_number) : t('فاتورة نقاط بيع كاشير سريعة (POS)') }}">
                    <div id="hiddenItemInputs"></div>

                    @if($showPending)
                    <div class="grid grid-cols-2 gap-1.5">
                        <button type="button" onclick="holdCurrentCart()" class="py-1.5 px-2 bg-amber-100 hover:bg-amber-200 text-amber-900 text-[11px] font-bold rounded-lg border border-amber-300 transition">
                            {{ t('تعليق الفاتورة (F9)') }}
                        </button>
                        <button type="button" onclick="recallHeldCart()" id="btnRecallCart" class="py-1.5 px-2 bg-sky-100 hover:bg-sky-200 text-sky-900 text-[11px] font-bold rounded-lg border border-sky-300 transition">
                            {{ t('استرجاع معلّقة') }} (<span id="heldCount">0</span>)
                        </button>
                    </div>
                    @endif

                    <div class="grid grid-cols-2 gap-2 pt-2">
                        <button
                            type="button"
                            onclick="submitCheckout(currentPreviewMode === 'split' ? 'split' : (currentPreviewMode === 'credit' ? 'credit' : 'cash'))"
                            id="btnCashPay"
                            disabled
                            class="py-2.5 px-2 sm:px-3 bg-[#1F2E4A] hover:bg-[#243b2a] disabled:opacity-40 text-white text-xs font-bold rounded-xl shadow flex items-center justify-center gap-1.5 transition"
                        >
                            <span id="btnPrimaryPayLabel">{{ t('دفع نقدي (F2)') }}</span>
                        </button>
                        <button
                            type="button"
                            onclick="submitCheckout('card')"
                            id="btnCardPay"
                            disabled
                            class="py-2.5 px-2 sm:px-3 bg-emerald-700 hover:bg-emerald-800 disabled:opacity-40 text-white text-xs font-bold rounded-xl shadow flex items-center justify-center gap-1.5 transition"
                        >
                            {{ t('دفع ببطاقة (فيزا)') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Recent POS Sales & Inline Void/Return Drawer (QA-057) -->
<div id="recentSalesModal" class="hidden fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4 overflow-y-auto no-print">
    <div class="bg-white rounded-2xl max-w-3xl w-full p-5 shadow-2xl space-y-4 my-8" dir="{{ $isEn ? 'ltr' : 'rtl' }}">
        <div class="flex justify-between items-center border-b pb-2.5">
            <h4 class="font-black text-sm text-[#1F2E4A]">{{ t('أحدث فواتير الكاشير — إعادة طباعة أو إلغاء/مرتجع') }}</h4>
            <button type="button" onclick="document.getElementById('recentSalesModal').classList.add('hidden')" class="text-gray-500 hover:text-gray-700 font-bold text-xs">{{ t('[إغلاق]') }}</button>
        </div>
        <div class="overflow-x-auto max-h-[60vh]">
            <table class="w-full text-start text-xs">
                <thead class="bg-[#1F2E4A] text-white font-bold">
                    <tr>
                        <th class="p-2">{{ t('رقم الفاتورة') }}</th>
                        <th class="p-2">{{ t('الوقت') }}</th>
                        <th class="p-2">{{ t('العميل') }}</th>
                        <th class="p-2">{{ t('الدفع') }}</th>
                        <th class="p-2 text-end font-mono">{{ t('الإجمالي') }}</th>
                        <th class="p-2 text-center">{{ t('إجراءات') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    @forelse(($recentPosInvoices ?? collect()) as $ri)
                        @php
                            $rThermalUrl = route('erp.invoices.print', ['id' => $ri->id, 'format' => 'thermal', 'autoprint' => 1]);
                            $rTime = strlen((string) ($ri->created_at ?? '')) >= 16 ? substr((string) $ri->created_at, 11, 5) : ($ri->date ?? '');
                            $rMeta = !empty($ri->custom_data) ? json_decode((string) $ri->custom_data, true) : [];
                            $rMode = is_array($rMeta) ? ($rMeta['payment_mode'] ?? $ri->payment_method) : $ri->payment_method;
                        @endphp
                        <tr class="{{ !empty($ri->reversed_at) ? 'bg-rose-50/60 text-gray-400 line-through' : 'hover:bg-gray-50' }}">
                            <td class="p-2 font-mono font-bold text-[#1F2E4A]">{{ $ri->invoice_no }}</td>
                            <td class="p-2 font-mono">{{ $rTime }}</td>
                            <td class="p-2">{{ $ri->contact_name }}</td>
                            <td class="p-2 font-bold">
                                {{ match($rMode) { 'cash' => t('نقدي'), 'card' => t('بطاقة'), 'split' => t('مقسّم'), 'credit' => t('ذمم'), default => $rMode } }}
                            </td>
                            <td class="p-2 text-end font-mono font-bold">{{ number_format((float) $ri->grand_total, 3) }} {{ $currency }}</td>
                            <td class="p-2 text-center">
                                <div class="inline-flex items-center gap-1">
                                    <button type="button" onclick="printPosThermalSilent(@js($rThermalUrl))" class="px-2 py-1 bg-[#1F2E4A] text-white rounded text-[10px] font-bold">80mm</button>
                                    @if(empty($ri->reversed_at))
                                        <form method="POST" action="{{ route('erp.pos.invoices.reverse', $ri->id) }}" class="inline" onsubmit="return promptPosVoidReason(this, @js($ri->invoice_no))">
                                            @csrf
                                            <input type="hidden" name="reason" value="">
                                            <button type="submit" class="px-2 py-1 bg-rose-600 hover:bg-rose-700 text-white rounded text-[10px] font-bold">{{ t('إلغاء / عكس') }}</button>
                                        </form>
                                    @else
                                        <span class="px-2 py-0.5 rounded bg-rose-100 text-rose-700 text-[10px] font-bold no-underline">{{ t('ملغاة') }}</span>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-6 text-center text-gray-400">{{ t('لا توجد فواتير POS مسجلة في هذه الوردية بعد.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal: Camera Scanner -->
<div id="cameraScannerModal" onclick="if(event.target === this) closeCameraScannerModal()" class="hidden fixed inset-0 z-50 bg-black/70 flex items-center justify-center p-4 no-print">
    <div class="bg-white rounded-2xl max-w-md w-full p-5 space-y-4 shadow-2xl" dir="{{ $isEn ? 'ltr' : 'rtl' }}">
        <div class="flex justify-between items-center border-b pb-2">
            <h4 class="font-bold text-sm text-[#1F2E4A]">{{ t('مسح رمز QR أو الباركود بكاميرا الجهاز') }}</h4>
            <button type="button" onclick="closeCameraScannerModal()" class="text-gray-500 hover:text-gray-700 font-bold text-xs">{{ t('[إغلاق]') }}</button>
        </div>
        <div class="bg-black rounded-xl overflow-hidden min-h-[250px] flex items-center justify-center p-1">
            <div id="cameraVideo" class="w-full"></div>
        </div>
        <p class="text-[11px] text-gray-500 text-center">{{ t('وجّه الكاميرا نحو باركود أو رمز QR الصنف، وسيتم إدراجه تلقائياً في السلة فور قراءته.') }}</p>
        <div class="flex justify-end pt-2 border-t">
            <button type="button" onclick="closeCameraScannerModal()" class="px-4 py-1.5 bg-gray-100 font-bold text-xs rounded-xl">{{ t('إلغاء') }}</button>
        </div>
    </div>
</div>

<!-- Modal: Test Barcodes & QR Codes -->
<div id="testQrModal" class="hidden fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4 no-print">
    <div class="bg-white rounded-2xl max-w-2xl w-full p-6 space-y-4 shadow-2xl max-h-[85vh] overflow-y-auto" dir="{{ $isEn ? 'ltr' : 'rtl' }}">
        <div class="flex justify-between items-center border-b pb-3">
            <div>
                <h4 class="font-bold text-sm text-[#1F2E4A]">{{ t('أكواد QR والباركود لاختبار القارئ المباشر') }}</h4>
                <p class="text-xs text-gray-500">{{ t('وجّه قارئ الباركود أو الـ QR نحو الشاشة لتجربة الإضافة التلقائية الفورية') }}</p>
            </div>
            <button type="button" onclick="document.getElementById('testQrModal').classList.add('hidden')" class="text-gray-500 hover:text-gray-700 font-bold text-xs">{{ t('[إغلاق]') }}</button>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            @foreach($products as $p)
            <div class="p-4 border rounded-xl bg-gray-50 flex flex-col items-center text-center space-y-2 hover:border-[#1F2E4A] transition">
                <span class="text-xs font-bold text-gray-800">{{ ($isEn && !empty($p->name_en)) ? $p->name_en : $p->name }}</span>
                <span class="text-[10px] text-gray-500 font-mono">{{ $p->code }} • {{ $p->barcode }}</span>
                <div class="bg-white p-2 rounded-lg border shadow-sm inline-flex items-center justify-center">
                    {!! \App\Services\Security\TotpService::renderQrSvg((string) ($p->barcode ?: $p->code), 112) !!}
                </div>
                <span class="text-xs font-black text-[#1F2E4A]">{{ number_format((float) $p->sale_price, 3) }} {{ $currency }}</span>
                <button type="button" data-scan-code="{{ $p->barcode ?: $p->code }}" onclick="simulateScan(this.dataset.scanCode)" class="px-3 py-1 bg-[#1F2E4A] hover:bg-[#343A40] text-white text-[11px] font-bold rounded-lg transition">
                    {{ t('محاكاة المسح الآن') }}
                </button>
            </div>
            @endforeach
        </div>
    </div>
</div>

<script>
    let cart = [];
    const defaultTaxRate = {{ $defaultTaxRate }};
    const isTaxInclusive = {{ $isTaxInclusive ? 'true' : 'false' }};
    const canCheckoutShift = {{ $canCheckoutShift ? 'true' : 'false' }};
    const isEnLocale = {{ $isEn ? 'true' : 'false' }};
    const currency = @json($currency);
    const activeCampaigns = @json($campaignsPayload);
    const defaultUnitLabel = @json(t('قطعة'));
    const discountLabelText = @json(t('إجمالي الخصم:'));
    const pointsUnitLabel = @json(t('نقطة'));
    const todayDateStr = @json($todayStr);

    let currentPreviewMode = 'cash';
    let lastComputedGrand = 0;
    let lastScanId = null;
    let lastScanAt = 0;

    function printPosThermalSilent(url) {
        const frame = document.getElementById('posSilentPrintFrame');
        if (frame) {
            frame.src = url + (url.includes('?') ? '&' : '?') + '_t=' + Date.now();
        }
    }

    function togglePosFocusMode() {
        document.body.classList.toggle('pos-focus-mode');
        const active = document.body.classList.contains('pos-focus-mode');
        const lbl = document.getElementById('posFocusLabel');
        if (lbl) lbl.textContent = active ? @json(t('إظهار القائمة')) : @json(t('ملء الشاشة'));
    }

    function promptPosVoidReason(form, invNo) {
        const reason = window.prompt(@json(t('أدخل سبب إلغاء / عكس الفاتورة')) + ' (' + invNo + '):', @json(t('مرتجع عميل - كاشير POS')));
        if (!reason || reason.trim().length < 3) {
            return false;
        }
        form.querySelector('input[name="reason"]').value = reason.trim();
        return true;
    }

    document.addEventListener('DOMContentLoaded', function () {
        WatheeqScanner.init(function (product) {
            const now = Date.now();
            if (product && product.id === lastScanId && (now - lastScanAt) < 250) {
                return;
            }
            lastScanId = product ? product.id : null;
            lastScanAt = now;
            addToCart(product);
        }, 'barcodeInput');
        updateHeldBadge();
    });

    function addToCart(product) {
        const displayName = (isEnLocale && product.name_en) ? product.name_en : product.name;
        const itemTax = product.is_tax_exempt
            ? 0
            : (product.tax_rate !== undefined && product.tax_rate !== null ? parseFloat(product.tax_rate) : defaultTaxRate);

        if (product.expiry_date && product.expiry_date < todayDateStr) {
            WatheeqScanner.showToast(@json(t('تحذير: هذا الصنف منتهي الصلاحية')) + ' (' + product.expiry_date + ')', false);
        }

        const existing = cart.find(item => item.id === product.id);
        if (existing) {
            existing.qty = Math.round((existing.qty + 1) * 1000) / 1000;
            WatheeqScanner.playBeep('increment');
            WatheeqScanner.showToast(`${@json(t('تمت زيادة كمية:'))} ${displayName} (${existing.qty})`, true);
        } else {
            cart.push({
                id: product.id,
                name: displayName,
                price: parseFloat(product.sale_price) || 0,
                unit: product.unit || defaultUnitLabel,
                qty: 1,
                discount_pct: 0,
                tax_rate: isNaN(itemTax) ? defaultTaxRate : itemTax,
            });
            WatheeqScanner.playBeep('success');
            WatheeqScanner.showToast(`${@json(t('تمت إضافة:'))} ${displayName}`, true);
        }
        renderCart();

        const input = document.getElementById('barcodeInput');
        if (input) {
            input.value = '';
            input.focus();
        }
    }

    function simulateScan(code) {
        document.getElementById('testQrModal').classList.add('hidden');
        WatheeqScanner.lookup(code).then(res => {
            if (res && res.found) {
                addToCart(res.product);
            } else {
                WatheeqScanner.playBeep('error');
                WatheeqScanner.showToast(@json(t('الصنف غير موجود: ')) + code, false);
            }
        });
    }

    function openCameraScannerModal() {
        const modal = document.getElementById('cameraScannerModal');
        if (modal) modal.classList.remove('hidden');
        try {
            WatheeqScanner.startCamera('cameraVideo', function (product) {
                closeCameraScannerModal();
                addToCart(product);
            });
        } catch (e) {}
    }

    function closeCameraScannerModal() {
        const modal = document.getElementById('cameraScannerModal');
        if (modal) modal.classList.add('hidden');
        try {
            if (window.WatheeqScanner && typeof WatheeqScanner.stopCamera === 'function') {
                WatheeqScanner.stopCamera('cameraVideo');
            }
        } catch (e) {
            // Never trap the cashier modal if camera was denied or not started
        } finally {
            if (modal) modal.classList.add('hidden');
            const input = document.getElementById('barcodeInput');
            if (input) input.focus();
        }
    }

    function updateQty(id, delta) {
        const item = cart.find(i => i.id === id);
        if (item) {
            item.qty = Math.round((item.qty + delta) * 1000) / 1000;
            if (item.qty <= 0) {
                cart = cart.filter(i => i.id !== id);
            }
        }
        renderCart();
    }

    function setExactQty(id, rawVal) {
        const item = cart.find(i => i.id === id);
        if (!item) return;
        const val = parseFloat(rawVal);
        if (!isNaN(val) && val > 0) {
            item.qty = Math.round(val * 1000) / 1000;
            renderTotalsOnly();
        }
    }

    function setItemDiscountPct(id, rawVal) {
        const item = cart.find(i => i.id === id);
        if (!item) return;
        const val = parseFloat(rawVal);
        item.discount_pct = (!isNaN(val) && val >= 0) ? Math.min(100, val) : 0;
        renderTotalsOnly();
    }

    function clearCart() {
        cart = [];
        renderCart();
    }

    function setPaymentPreviewMode(mode) {
        currentPreviewMode = mode;
        const tabs = { cash: 'pmTabCash', card: 'pmTabCard', split: 'pmTabSplit', credit: 'pmTabCredit' };
        Object.keys(tabs).forEach(k => {
            const b = document.getElementById(tabs[k]);
            if (b) {
                b.className = k === mode
                    ? 'py-1.5 rounded-lg bg-[#1F2E4A] text-white transition'
                    : 'py-1.5 rounded-lg bg-white text-gray-700 border hover:bg-gray-100 transition';
            }
        });
        document.getElementById('cashTenderedBox')?.classList.toggle('hidden', mode !== 'cash');
        document.getElementById('splitPaymentBox')?.classList.toggle('hidden', mode !== 'split');

        const lbl = document.getElementById('btnPrimaryPayLabel');
        if (lbl) {
            lbl.textContent = mode === 'split'
                ? @json(t('إتمام الدفع المقسّم'))
                : (mode === 'credit' ? @json(t('ترحيل ذمم للعميل')) : @json(t('دفع نقدي (F2)')));
        }
        renderTotalsOnly();
    }

    function resolveActiveCampaign(paymentMethod) {
        const sel = document.getElementById('campaignSelect');
        const choice = sel ? sel.value : 'auto';
        if (choice === 'none' || !activeCampaigns.length) {
            return { id: choice, rate: 0, multiplier: 1, title: '' };
        }
        const eligible = activeCampaigns.filter(c => c.type !== 'cards_prices' || paymentMethod === 'card');
        if (!eligible.length) {
            return { id: choice, rate: 0, multiplier: 1, title: '' };
        }
        if (choice !== 'auto') {
            const picked = eligible.find(c => String(c.id) === String(choice));
            return picked
                ? { id: String(picked.id), rate: picked.discount_rate, multiplier: picked.points_multiplier, title: picked.title }
                : { id: choice, rate: 0, multiplier: 1, title: '' };
        }
        let bestRate = 0;
        let bestTitle = '';
        let maxMult = 1;
        eligible.forEach(c => {
            if (c.discount_rate > bestRate) {
                bestRate = c.discount_rate;
                bestTitle = c.title;
            }
            if (c.points_multiplier > maxMult) {
                maxMult = c.points_multiplier;
                if (!bestTitle) bestTitle = c.title;
            }
        });
        return { id: 'auto', rate: bestRate, multiplier: maxMult, title: bestTitle };
    }

    function renderCart() {
        const container = document.getElementById('cartItemsList');
        const btnCash = document.getElementById('btnCashPay');
        const btnCard = document.getElementById('btnCardPay');

        if (cart.length === 0) {
            container.innerHTML = `
                <div id="emptyCartNotice" class="h-full flex flex-col items-center justify-center text-gray-400 text-center py-10">
                    <p class="text-xs font-bold text-gray-600">${@json(t('سلة الكاشير فارغة'))}</p>
                    <p class="text-[11px] text-gray-400 mt-1">${@json(t('امسح باركود أو اضغط على صنف لإضافته فوراً'))}</p>
                </div>
            `;
            btnCash.disabled = true;
            btnCard.disabled = true;
            renderTotalsOnly();
            return;
        }

        btnCash.disabled = !canCheckoutShift;
        btnCard.disabled = !canCheckoutShift;

        const escPosHtml = (v) => String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
        let html = '';

        cart.forEach(item => {
            const effPrice = item.price * (1 - ((item.discount_pct || 0) / 100));
            const lineTotal = Math.round(effPrice * item.qty * 1000) / 1000;
            const safeId = Number(item.id) || 0;
            html += `
                <div class="p-2 rounded-lg border border-gray-200 bg-gray-50 space-y-1.5 text-xs">
                    <div class="flex justify-between items-start gap-2">
                        <div class="flex-1 min-w-0">
                            <h5 class="font-bold text-gray-800 line-clamp-1">${escPosHtml(item.name)}</h5>
                            <span class="text-[10px] text-gray-500 font-mono">${item.price.toFixed(3)} ${escPosHtml(currency)} · VAT ${item.tax_rate}%</span>
                        </div>
                        <span id="cartLineTot_${safeId}" class="font-black text-[#1F2E4A] font-mono shrink-0">${lineTotal.toFixed(3)}</span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center border border-gray-300 rounded bg-white">
                            <button type="button" onclick="updateQty(${safeId}, -1)" class="px-2 py-0.5 hover:bg-gray-100 font-bold">-</button>
                            <input type="number" step="0.001" min="0.001" value="${item.qty}" onchange="setExactQty(${safeId}, this.value)" oninput="setExactQty(${safeId}, this.value)" class="w-16 text-center font-bold font-mono text-[11px] focus:outline-none">
                            <button type="button" onclick="updateQty(${safeId}, 1)" class="px-2 py-0.5 hover:bg-gray-100 font-bold">+</button>
                        </div>
                        <div class="flex items-center gap-1 text-[10px] text-gray-600">
                            <span>${@json(t('خصم%'))}</span>
                            <input type="number" step="0.5" min="0" max="100" value="${item.discount_pct || 0}" oninput="setItemDiscountPct(${safeId}, this.value)" class="w-12 px-1 py-0.5 border rounded bg-white font-mono text-center">
                        </div>
                    </div>
                </div>
            `;
        });

        container.innerHTML = html;
        renderTotalsOnly();
    }

    function renderTotalsOnly() {
        let grossFils = 0;
        const rows = cart.map(item => {
            const effPrice = Math.round(item.price * (1 - ((item.discount_pct || 0) / 100)) * 1000) / 1000;
            const gFils = Math.round(effPrice * item.qty * 1000);
            grossFils += gFils;
            const el = document.getElementById('cartLineTot_' + item.id);
            if (el) el.textContent = (gFils / 1000).toFixed(3);
            return { item, gFils };
        });

        const previewPayMethod = currentPreviewMode === 'card' ? 'card' : 'cash';
        const previewCamp = resolveActiveCampaign(previewPayMethod);

        const campDiscFils = previewCamp.rate > 0 ? Math.round(grossFils * previewCamp.rate / 100) : 0;
        const rawManual = parseFloat(document.getElementById('manualDiscountInput')?.value || '0') || 0;
        const manualType = document.getElementById('manualDiscountType')?.value || 'amount';
        const manualDiscFils = manualType === 'percent'
            ? Math.round(grossFils * Math.min(100, Math.max(0, rawManual)) / 100)
            : Math.round(Math.max(0, rawManual) * 1000);

        const totalDiscFils = Math.min(grossFils, campDiscFils + manualDiscFils);

        let allocated = 0;
        let netFils = 0;
        let taxFils = 0;
        let grandFils = 0;
        rows.forEach((r, idx) => {
            const disc = grossFils > 0
                ? (idx === rows.length - 1 ? totalDiscFils - allocated : Math.floor(totalDiscFils * r.gFils / grossFils))
                : 0;
            allocated += disc;
            const base = r.gFils - disc;
            const rate = r.item.tax_rate;
            if (isTaxInclusive) {
                const lineGrand = base;
                const lineNet = rate > 0 ? Math.round(lineGrand / (1 + rate / 100)) : lineGrand;
                netFils += lineNet;
                taxFils += (lineGrand - lineNet);
                grandFils += lineGrand;
            } else {
                const lineNet = base;
                const lineTax = rate > 0 ? Math.round(lineNet * rate / 100) : 0;
                netFils += lineNet;
                taxFils += lineTax;
                grandFils += (lineNet + lineTax);
            }
        });

        lastComputedGrand = grandFils / 1000;
        updateTotals(totalDiscFils / 1000, netFils / 1000, taxFils / 1000, lastComputedGrand, previewCamp.rate, previewCamp.multiplier);
        updateChangeDue();
        if (currentPreviewMode === 'split') {
            syncSplitCardFromCash();
        }
    }

    function updateTotals(disc, sub, tax, grand, rate, multiplier) {
        const discRow = document.getElementById('discountRow');
        const discDisp = document.getElementById('discountDisplay');
        const discLabel = document.getElementById('discountLabel');
        if (discRow && discDisp) {
            if (disc > 0) {
                discRow.classList.remove('hidden');
                if (discLabel) discLabel.textContent = rate > 0 ? `${discountLabelText} (${rate}%)` : discountLabelText;
                discDisp.textContent = `-${disc.toFixed(3)} ${currency}`;
            } else {
                discRow.classList.add('hidden');
            }
        }

        const pointsBadge = document.getElementById('loyaltyPointsBadge');
        if (pointsBadge) {
            const pts = Math.floor(grand * multiplier);
            if (activeCampaigns.length && (multiplier > 1 || pts > 0)) {
                pointsBadge.classList.remove('hidden');
                pointsBadge.textContent = `+${pts} ${pointsUnitLabel} (${multiplier}X)`;
            } else {
                pointsBadge.classList.add('hidden');
            }
        }

        document.getElementById('subtotalDisplay').innerText = sub.toFixed(3) + ' ' + currency;
        document.getElementById('taxDisplay').innerText = tax.toFixed(3) + ' ' + currency;
        document.getElementById('grandTotalDisplay').innerText = grand.toFixed(3) + ' ' + currency;

        document.getElementById('formSubtotal').value = sub.toFixed(3);
        document.getElementById('formTaxTotal').value = tax.toFixed(3);
        document.getElementById('formGrandTotal').value = grand.toFixed(3);
    }

    function setExactTender() {
        const inp = document.getElementById('cashTenderedInput');
        if (inp) {
            inp.value = lastComputedGrand.toFixed(3);
            updateChangeDue();
        }
    }

    function setTenderAmount(amt) {
        const inp = document.getElementById('cashTenderedInput');
        if (inp) {
            inp.value = Number(amt).toFixed(3);
            updateChangeDue();
        }
    }

    function updateChangeDue() {
        const tender = parseFloat(document.getElementById('cashTenderedInput')?.value || '0') || 0;
        const change = Math.max(0, tender - lastComputedGrand);
        const disp = document.getElementById('changeDueDisplay');
        if (disp) disp.textContent = change.toFixed(3);
    }

    function syncSplitCardFromCash() {
        const cashInp = document.getElementById('splitCashInput');
        const cardInp = document.getElementById('splitCardInput');
        if (!cashInp || !cardInp) return;
        const cashVal = Math.min(lastComputedGrand, Math.max(0, parseFloat(cashInp.value || '0') || 0));
        const cardVal = Math.max(0, lastComputedGrand - cashVal);
        cardInp.value = cardVal.toFixed(3);
    }

    function submitCheckout(method) {
        if (cart.length === 0 || !canCheckoutShift) return;

        document.getElementById('formPaymentMethod').value = method;
        const custSel = document.getElementById('posCustomerSelect');
        if (custSel) document.getElementById('formCustomerId').value = custSel.value;

        const campSel = document.getElementById('campaignSelect');
        if (document.getElementById('formCampaignId')) {
            document.getElementById('formCampaignId').value = campSel ? campSel.value : 'auto';
        }

        const manDisc = document.getElementById('manualDiscountInput');
        const manType = document.getElementById('manualDiscountType');
        document.getElementById('formManualDiscount').value = manDisc ? (manDisc.value || '0') : '0';
        document.getElementById('formManualDiscountType').value = manType ? manType.value : 'amount';

        const tenderInp = document.getElementById('cashTenderedInput');
        document.getElementById('formCashTendered').value = tenderInp ? tenderInp.value : '';

        if (method === 'split') {
            syncSplitCardFromCash();
            document.getElementById('formSplitCash').value = document.getElementById('splitCashInput')?.value || '0';
            document.getElementById('formSplitCard').value = document.getElementById('splitCardInput')?.value || '0';
        }

        const hiddenDiv = document.getElementById('hiddenItemInputs');
        hiddenDiv.innerHTML = '';

        cart.forEach((item, idx) => {
            const fields = [
                ['product_id', item.id],
                ['name', item.name],
                ['unit', item.unit],
                ['price', item.price],
                ['qty', item.qty],
                ['discount_pct', item.discount_pct || 0],
                ['tax_rate', item.tax_rate],
            ];
            fields.forEach(([key, val]) => {
                const inp = document.createElement('input');
                inp.type = 'hidden';
                inp.name = `items[${idx}][${key}]`;
                inp.value = String(val ?? '');
                hiddenDiv.appendChild(inp);
            });
        });

        document.getElementById('posCheckoutForm').submit();
    }

    function filterProducts() {
        const cat = document.getElementById('categoryFilter')?.value || 'all';
        const q = (document.getElementById('posGridSearch')?.value || '').trim().toLowerCase();
        const cards = document.querySelectorAll('.product-card');
        cards.forEach(c => {
            const catMatch = (cat === 'all' || c.dataset.category === cat);
            const textMatch = (!q || (c.dataset.search || '').includes(q));
            c.style.display = (catMatch && textMatch) ? 'flex' : 'none';
        });
    }

    function updateHeldBadge() {
        const list = JSON.parse(localStorage.getItem('watheeq_pos_held') || '[]');
        const el = document.getElementById('heldCount');
        if (el) el.textContent = String(list.length);
    }

    function holdCurrentCart() {
        if (!cart.length) return;
        const list = JSON.parse(localStorage.getItem('watheeq_pos_held') || '[]');
        list.push({ time: new Date().toLocaleTimeString(), items: cart });
        localStorage.setItem('watheeq_pos_held', JSON.stringify(list));
        cart = [];
        renderCart();
        updateHeldBadge();
    }

    function recallHeldCart() {
        const list = JSON.parse(localStorage.getItem('watheeq_pos_held') || '[]');
        if (!list.length) return;
        const popped = list.pop();
        localStorage.setItem('watheeq_pos_held', JSON.stringify(list));
        cart = popped.items || [];
        renderCart();
        updateHeldBadge();
    }

    // Safe Keyboard Shortcuts (Cart Clear moved off F5 -> F8 so browser refresh never conflicts — QA-056)
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            const camModal = document.getElementById('cameraScannerModal');
            if (camModal && !camModal.classList.contains('hidden')) {
                closeCameraScannerModal();
            }
        }
        if (e.key === 'F2') { e.preventDefault(); if (cart.length && canCheckoutShift) submitCheckout('cash'); }
        if (e.key === 'F8') { e.preventDefault(); clearCart(); }
        if (e.key === 'F9') { e.preventDefault(); holdCurrentCart(); }
    });
</script>
@endsection
