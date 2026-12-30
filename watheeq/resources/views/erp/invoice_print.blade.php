@extends('layouts.app')

@section('title', t('معاينة وطباعة الفاتورة | وثيق ERP'))

@section('content')
@php
    $tpl = $printTemplate ?? \App\Services\Platform\PrintTemplateService::forDocument('sales_invoice', $tenant->id ?? null);
    $h = (array) ($tpl->header_fields ?? []);
    $c = (array) ($tpl->content_fields ?? []);
    $f = (array) ($tpl->footer_fields ?? []);
    $accent = \App\Services\Platform\PrintTemplateService::sanitizeHexColor($tpl->header_color ?? '#1F2E4A');
    $currency = $tenant->currency ?? 'JOD';
    $companyDisplayName = (app()->getLocale() === 'en' && !empty($tenant->name_en)) ? $tenant->name_en : ($tenant->name ?? t('وثيق لإدارة الأعمال'));
    $isSmall = !empty($h['small_print_size']);
    $footerAlignClass = !empty($f['align_center']) ? 'text-center' : (!empty($f['align_left']) ? 'text-end' : 'text-start');
    $totalQty = $items->sum('quantity') ?: 1;
    $invType = (string) ($invoice->type ?? 'sale');
    $isPurchaseDoc = in_array($invType, ['purchase', 'return_purchase', 'purchase_return'], true);

    // QA-116: Derive actual effective tax rate on this invoice (never hardcode 16%)
    $invSubtotalNum = (float) ($invoice->subtotal ?? 0);
    $invTaxNum = (float) ($invoice->tax_total ?? 0);
    $invDiscountNum = (float) ($invoice->discount_total ?? 0);
    if ($invSubtotalNum > 0.0005) {
        $effectiveTaxRate = $invTaxNum > 0.0005 ? round(($invTaxNum / $invSubtotalNum) * 100, 2) : 0.0;
    } else {
        $effectiveTaxRate = (float) ($tenant->tax_rate ?? 16);
    }
    $fmtTaxRate = rtrim(rtrim(number_format($effectiveTaxRate, 2, '.', ''), '0'), '.');

    // QA-084: Actual invoice creation time (never now())
    $invoiceCreatedTime = !empty($invoice->created_at)
        ? \Carbon\Carbon::parse($invoice->created_at)->format('H:i')
        : '';

    // QA-012: Void / Reversed state detection
    $isVoidedPrint = !empty($invoice->reversed_at)
        || in_array((string) ($invoice->status ?? ''), ['reversed', 'cancelled', 'void'], true)
        || (string) ($invoice->document_status ?? '') === 'reversed';

    // QA-029: Tenant logo resolution when enabled in print_templates
    $rawLogo = $tenant->logo ?? ($tenant->logo_url ?? ($tenant->logo_path ?? null));
    $tenantLogoSrc = null;
    if (!empty($rawLogo) && (!isset($h['company_logo']) || !empty($h['company_logo']))) {
        $rawLogoStr = trim((string) $rawLogo);
        $tenantLogoSrc = preg_match('/^(https?:\/\/|\/|data:image\/)/i', $rawLogoStr)
            ? $rawLogoStr
            : '/storage/' . ltrim($rawLogoStr, '/');
    }

    // QA-028: Parse POS / custom_data metadata
    $customData = is_string($invoice->custom_data ?? null)
        ? (json_decode($invoice->custom_data, true) ?: [])
        : (array) ($invoice->custom_data ?? []);

    // QA-011 & QA-028: Safe QR data URI (supports existing SVG URI, raw Base64 TLV EINV_QR, or offline TLV fallback)
    $qrImageSrc = null;
    $rawQr = trim((string) ($invoice->jofotara_qr ?? ''));
    if ($rawQr !== '') {
        if (str_starts_with($rawQr, 'data:image/')) {
            $qrImageSrc = $rawQr;
        } else {
            try {
                $qrImageSrc = 'data:image/svg+xml;base64,' . base64_encode(\App\Services\Security\TotpService::renderQrSvg($rawQr, 180));
            } catch (\Throwable) {
                $qrImageSrc = null;
            }
        }
    } elseif ($invType === 'sale' || ($customData['source'] ?? '') === 'pos') {
        try {
            $packTlv = static function (int $tag, string $val): string {
                return chr($tag) . chr(strlen($val)) . $val;
            };
            $isoTs = !empty($invoice->created_at)
                ? \Carbon\Carbon::parse($invoice->created_at)->format('Y-m-d\TH:i:s\Z')
                : (($invoice->date ?? date('Y-m-d')) . 'T00:00:00Z');
            $tlvPayload = $packTlv(1, (string) ($tenant->name ?? 'Watheeq ERP'))
                . $packTlv(2, (string) ($tenant->tax_number ?? ''))
                . $packTlv(3, $isoTs)
                . $packTlv(4, number_format((float) ($invoice->grand_total ?? 0), 3, '.', ''))
                . $packTlv(5, number_format((float) ($invoice->tax_total ?? 0), 3, '.', ''));
            $qrImageSrc = 'data:image/svg+xml;base64,' . base64_encode(\App\Services\Security\TotpService::renderQrSvg(base64_encode($tlvPayload), 180));
        } catch (\Throwable) {
            $qrImageSrc = null;
        }
    }

    $paymentLabels = [
        'cash' => t('نقداً'),
        'card' => t('بطاقة / فيزا'),
        'cheque' => t('شيك'),
        'bank_transfer' => t('تحويل بنكي'),
        'mixed' => t('دفع مختلط (نقد + بطاقة)'),
        'credit' => t('آجل'),
    ];
    $effectivePaymentMethod = (($invoice->settlement_type ?? null) === 'bank_transfer')
        ? 'bank_transfer'
        : ($invoice->payment_method ?? 'credit');
    $paymentMethodLabel = $paymentLabels[$effectivePaymentMethod] ?? t('آجل');

    $docTitleA4 = match ($invType) {
        'sale' => t('فاتورة مبيعات ضريبية'),
        'purchase' => t('فاتورة مشتريات وتوريد'),
        'return_sale', 'sales_return', 'sale_return' => t('مردودات مبيعات / إشعار دائن'),
        'return_purchase', 'purchase_return' => t('مردودات مشتريات / إشعار مدين'),
        default => t('فاتورة ضريبية'),
    };
    $docTitleThermal = match ($invType) {
        'sale' => t('فاتورة مبيعات ضريبية'),
        'purchase' => t('فاتورة مشتريات'),
        'return_sale', 'sales_return', 'sale_return' => t('مردودات مبيعات'),
        'return_purchase', 'purchase_return' => t('مردودات مشتريات'),
        default => t('إيصال ضريبي'),
    };

    $formatParam = request()->query('format');
    $isThermal = $formatParam !== null ? ($formatParam === 'thermal') : !empty($h['thermal_default']);

    // Column visibility flags (driven 100% by Print Options)
    $showRowNo   = !empty($c['row_number']);
    $showItemNo  = !empty($c['item_no']);
    $showName    = !isset($c['item_name']) || !empty($c['item_name']);
    $showUnit    = !empty($c['unit']);
    $showQty     = !isset($c['quantity']) || !empty($c['quantity']);
    $showPrice   = !isset($c['price']) || !empty($c['price']);
    $showDisc    = !empty($c['discount']) || !empty($c['discount_pct']);
    $showNet     = !empty($c['total_before_tax']);
    $showTax     = !empty($c['tax']) || !empty($c['vat_amount']) || !empty($c['tax_rate']);
    $showTotal   = !isset($c['total']) || !empty($c['total']);
    $colCount    = (int)$showRowNo + (int)$showItemNo + (int)$showName + (int)$showUnit + (int)$showQty + (int)$showPrice + (int)$showDisc + (int)$showNet + (int)$showTax + (int)$showTotal;

    $fallbackTerms = t('البضاعة المباعة خاضعة للشروط والضمان وسياسة الاستبدال خلال 3 أيام بموجب الفاتورة الرسمية.');
    $finalTerms = !empty($renderedNotes) ? $renderedNotes : (!empty($tenant->invoice_notes) ? $tenant->invoice_notes : $fallbackTerms);
@endphp
<div class="space-y-4 font-sans {{ $isSmall ? 'text-[10px]' : 'text-xs' }}" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

    <!-- Action Bar -->
    <div class="bg-white p-3 sm:p-4 rounded-xl border border-gray-200 shadow-sm flex flex-col sm:flex-row justify-between items-stretch sm:items-center gap-3 no-print">
        <div class="flex items-center gap-2 sm:gap-3 flex-wrap">
            <span class="font-bold text-gray-800 text-sm">{{ t('معاينة المستند الضريبي:') }}</span>
            <span class="font-mono font-bold text-base bidi-ltr" style="color: {{ $accent }}">{{ $invoice->invoice_no }}</span>
            @if($isVoidedPrint)
                <span class="px-2.5 py-0.5 rounded-full bg-rose-100 text-rose-800 font-black text-xs border border-rose-300">{{ t('ملغاة / معكوسة (VOID)') }}</span>
            @endif
        </div>
        <div class="grid grid-cols-2 sm:flex gap-2 sm:flex-wrap">
            <button type="button" onclick="watheeqPrint('printableA4Area', 'a4')" class="px-4 sm:px-5 py-2.5 sm:py-2 text-white rounded-lg font-bold shadow-sm transition cursor-pointer inline-flex items-center justify-center gap-1.5 text-xs" style="background-color: {{ $accent }}">
                <i class="bi bi-printer"></i>
                <span>{{ t('طباعة الفاتورة (A4)') }}</span>
            </button>
            <button type="button" onclick="watheeqPrint('printableThermalArea', 'thermal')" class="px-3 sm:px-4 py-2.5 sm:py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg font-bold shadow-sm transition cursor-pointer inline-flex items-center justify-center gap-1.5 text-xs">
                <i class="bi bi-receipt"></i>
                <span>{{ t('طباعة حراري (80mm)') }}</span>
            </button>
            <a href="{{ route('erp.invoices.print', ['id' => $invoice->id, 'format' => $isThermal ? 'a4' : 'thermal']) }}" class="px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-800 rounded-lg font-bold border border-slate-300 transition text-center text-xs">
                {{ $isThermal ? t('معاينة A4') : t('معاينة حراري 80mm') }}
            </a>
            <a href="{{ route('erp.settings.print_options', ['type' => $docType ?? 'sales_invoice']) }}" class="px-3 py-2 bg-amber-50 hover:bg-amber-100 text-amber-900 rounded-lg font-bold border border-amber-300 transition text-center text-xs">
                {{ t('تخصيص خيارات الطباعة') }}
            </a>
            @php
                $canAccounting = isset($hasModule) && is_callable($hasModule) ? $hasModule('accounting') : true;
            @endphp
            @if($canAccounting)
                <a href="{{ route('erp.invoices') }}" class="col-span-2 sm:col-span-1 px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg font-bold border transition text-center text-xs">
                    {{ t('رجوع لقائمة الفواتير') }}
                </a>
            @else
                <a href="{{ route('erp.pos') }}" class="col-span-2 sm:col-span-1 px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg font-bold border transition text-center text-xs">
                    {{ t('رجوع لشاشة الكاشير') }}
                </a>
            @endif
        </div>
    </div>

    <!-- =========================================================================
         CONTAINER 1: PURPOSE-BUILT 80MM THERMAL RECEIPT (#printableThermalArea)
         QA-010, QA-011, QA-012, QA-013, QA-028, QA-029, QA-084, QA-085, QA-116
         ========================================================================= -->
    <div id="printableThermalArea" class="{{ $isThermal ? '' : 'hidden ' }}relative bg-white text-gray-900 border border-gray-300 shadow-sm p-3 max-w-[302px] mx-auto font-sans text-[11px] leading-snug space-y-2 overflow-hidden" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
        @if($isVoidedPrint)
            <div class="pointer-events-none select-none absolute inset-0 flex items-center justify-center z-10">
                <span class="text-3xl font-black tracking-widest text-rose-600/20 border-4 border-rose-600/25 px-3 py-1 rounded uppercase -rotate-12">VOID</span>
            </div>
            <div class="relative z-20 p-2 rounded border-2 border-rose-600 bg-rose-50 text-rose-800 text-center font-black text-[11px]">
                {{ t('فاتورة ملغاة / معكوسة (VOID / REVERSED)') }}
                @if(!empty($invoice->reversal_reason))
                    <span class="block text-[9px] font-bold mt-0.5">{{ t('السبب:') }} {{ $invoice->reversal_reason }}</span>
                @endif
            </div>
        @endif

        <div class="text-center border-b border-dashed border-gray-500 pb-2 space-y-0.5">
            @if($tenantLogoSrc)
                <img src="{{ $tenantLogoSrc }}" alt="{{ $companyDisplayName }}" class="h-10 w-auto max-w-[140px] mx-auto mb-1 object-contain">
            @endif
            <div class="text-sm font-black text-gray-900">{{ $companyDisplayName }}</div>
            @if(!empty($renderedHeader) && trim($renderedHeader) !== trim($companyDisplayName) && trim($renderedHeader) !== trim((string) ($tenant->name ?? '')))
                <div class="text-[9px] font-bold text-slate-700">{!! nl2br(e($renderedHeader)) !!}</div>
            @endif
            @if(!empty($tenant->tax_number))
                <div class="text-[10px] text-gray-700">{{ t('الرقم الضريبي:') }} <span class="font-mono font-bold bidi-ltr">{{ $tenant->tax_number }}</span></div>
            @endif
            @if(!empty($tenant->phone))
                <div class="text-[10px] text-gray-700">{{ t('هاتف:') }} <span class="font-mono bidi-ltr">{{ $tenant->phone }}</span></div>
            @endif
            @if(!empty($h['address']) && !empty($tenant->address))
                <div class="text-[9px] text-slate-600">{{ $tenant->address }}</div>
            @endif
            <div class="pt-1 text-[11px] font-black border-t border-dotted border-gray-400 mt-1">
                {{ $docTitleThermal }}
            </div>
        </div>

        <div class="text-[10px] space-y-0.5 border-b border-dashed border-gray-500 pb-2">
            <div class="flex justify-between gap-2">
                <span>{{ t('رقم الفاتورة:') }}</span>
                <strong class="font-mono bidi-ltr">{{ $invoice->invoice_no }}</strong>
            </div>
            <div class="flex justify-between gap-2">
                <span>{{ t('التاريخ:') }}</span>
                <span class="font-mono bidi-ltr">{{ $invoice->date }}@if($invoiceCreatedTime !== '') {{ $invoiceCreatedTime }}@endif</span>
            </div>
            <div class="flex justify-between gap-2">
                <span>{{ $isPurchaseDoc ? t('المورد:') : t('العميل:') }}</span>
                <span class="font-bold text-end">{{ $invoice->contact_name }}</span>
            </div>
            <div class="flex justify-between gap-2">
                <span>{{ t('الدفع:') }}</span>
                <span class="font-bold">{{ $paymentMethodLabel }}</span>
            </div>
            @if(!empty($customData['cashier_name']))
                <div class="flex justify-between gap-2">
                    <span>{{ t('الكاشير:') }}</span>
                    <span class="font-bold">{{ $customData['cashier_name'] }}</span>
                </div>
            @endif
            @if(!empty($customData['terminal']))
                <div class="flex justify-between gap-2">
                    <span>{{ t('نقطة البيع:') }}</span>
                    <span class="font-mono bidi-ltr">{{ $customData['terminal'] }}</span>
                </div>
            @endif
            @if(!empty($customData['table_number']))
                <div class="flex justify-between gap-2">
                    <span>{{ t('الطاولة:') }}</span>
                    <span class="font-mono font-bold">{{ $customData['table_number'] }}</span>
                </div>
            @endif
            @if($isVoidedPrint)
                <div class="flex justify-between gap-2 text-rose-700 font-black">
                    <span>{{ t('الحالة:') }}</span>
                    <span>{{ t('ملغاة / معكوسة (VOID)') }}</span>
                </div>
            @endif
        </div>

        <table class="w-full text-start text-[10px] border-collapse">
            <thead>
                <tr class="border-b border-dashed border-gray-500 font-black text-gray-900">
                    <th class="py-1 px-0.5 text-start">{{ t('الصنف') }}</th>
                    <th class="py-1 px-0.5 text-center num-cell">{{ t('ك') }}</th>
                    <th class="py-1 px-0.5 text-end font-mono num-cell">{{ t('السعر') }}</th>
                    <th class="py-1 px-0.5 text-end font-mono num-cell">{{ t('الإجمالي') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($items as $item)
                    <tr>
                        <td class="py-1 px-0.5 font-bold text-gray-900">{{ $item->item_name }}</td>
                        <td class="py-1 px-0.5 text-center font-mono num-cell">{{ rtrim(rtrim(number_format((float) $item->quantity, 3, '.', ''), '0'), '.') }}</td>
                        <td class="py-1 px-0.5 text-end font-mono num-cell"><span class="bidi-ltr">{{ number_format((float) $item->unit_price, 3) }}</span></td>
                        <td class="py-1 px-0.5 text-end font-mono font-bold num-cell"><span class="bidi-ltr">{{ number_format((float) $item->total, 3) }}</span></td>
                    </tr>
                @empty
                    <tr>
                        <td class="py-1 px-0.5 font-bold">{{ t('مبيعات عامة') }}</td>
                        <td class="py-1 px-0.5 text-center font-mono num-cell">1</td>
                        <td class="py-1 px-0.5 text-end font-mono num-cell"><span class="bidi-ltr">{{ number_format($invSubtotalNum, 3) }}</span></td>
                        <td class="py-1 px-0.5 text-end font-mono font-bold num-cell"><span class="bidi-ltr">{{ number_format((float) $invoice->grand_total, 3) }}</span></td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        <div class="space-y-1 text-[10.5px] border-t border-b border-dashed border-gray-500 py-2 print-totals print-avoid-break">
            <div class="flex justify-between gap-2">
                <span>{{ t('المجموع قبل الضريبة:') }}</span>
                <span class="font-mono num-cell bidi-ltr">{{ number_format($invSubtotalNum, 3) }} {{ $currency }}</span>
            </div>
            @if($invDiscountNum > 0.0005)
                <div class="flex justify-between gap-2">
                    <span>{{ t('الخصم:') }}@if(!empty($customData['campaign_title'])) ({{ $customData['campaign_title'] }})@endif</span>
                    <span class="font-mono num-cell bidi-ltr">-{{ number_format($invDiscountNum, 3) }} {{ $currency }}</span>
                </div>
            @endif
            <div class="flex justify-between gap-2">
                <span>{{ t('ضريبة المبيعات العامة (') }}{{ $fmtTaxRate }}%):</span>
                <span class="font-mono num-cell bidi-ltr">{{ number_format($invTaxNum, 3) }} {{ $currency }}</span>
            </div>
            <div class="flex justify-between gap-2 text-xs font-black border-t border-gray-600 pt-1">
                <span>{{ t('الإجمالي النهائي:') }}</span>
                <span class="font-mono num-cell bidi-ltr">{{ number_format((float) $invoice->grand_total, 3) }} {{ $currency }}</span>
            </div>
            @if(!empty($customData['cash_amount']) || !empty($customData['card_amount']))
                <div class="border-t border-dotted border-gray-400 pt-1 text-[9.5px] space-y-0.5">
                    @if(!empty($customData['cash_amount']))
                        <div class="flex justify-between gap-2">
                            <span>{{ t('المدفوع نقداً:') }}</span>
                            <span class="font-mono bidi-ltr">{{ number_format((float) $customData['cash_amount'], 3) }} {{ $currency }}</span>
                        </div>
                    @endif
                    @if(!empty($customData['card_amount']))
                        <div class="flex justify-between gap-2">
                            <span>{{ t('المدفوع بطاقة:') }}</span>
                            <span class="font-mono bidi-ltr">{{ number_format((float) $customData['card_amount'], 3) }} {{ $currency }}</span>
                        </div>
                    @endif
                </div>
            @endif
            @if(isset($customData['cash_tendered']) && (float) $customData['cash_tendered'] > 0)
                <div class="flex justify-between gap-2 text-[9.5px]">
                    <span>{{ t('المبلغ المستلم:') }}</span>
                    <span class="font-mono bidi-ltr">{{ number_format((float) $customData['cash_tendered'], 3) }} {{ $currency }}</span>
                </div>
            @endif
            @if(isset($customData['change_due']) && (float) $customData['change_due'] > 0)
                <div class="flex justify-between gap-2 text-[9.5px] font-bold">
                    <span>{{ t('الباقي للعميل:') }}</span>
                    <span class="font-mono bidi-ltr">{{ number_format((float) $customData['change_due'], 3) }} {{ $currency }}</span>
                </div>
            @endif
            @if(!empty($customData['loyalty_points_earned']) && (int) $customData['loyalty_points_earned'] > 0)
                <div class="flex justify-between gap-2 text-[9.5px] font-bold border-t border-dotted border-gray-400 pt-1">
                    <span>{{ t('نقاط الولاء المكتسبة:') }}</span>
                    <span class="font-mono bidi-ltr">+{{ (int) $customData['loyalty_points_earned'] }}</span>
                </div>
            @endif
        </div>

        <div class="text-center space-y-1.5 pt-1 print-qr-block print-avoid-break">
            @if((!empty($f['qr_tlv']) || empty($f)) && $qrImageSrc)
                <img src="{{ $qrImageSrc }}" alt="JoFotara QR" class="w-24 h-24 mx-auto border p-1 bg-white">
                @if(!empty($invoice->jofotara_uuid))
                    <div class="font-mono text-[8.5px] text-slate-700 break-all bidi-ltr">{{ $invoice->jofotara_uuid }}</div>
                @endif
            @endif
            @if(!empty($f['notes']) || empty($f))
                <div class="text-[9px] text-slate-700 leading-snug">{{ $finalTerms }}</div>
            @endif
            <div class="text-[10px] font-bold text-gray-800 pt-0.5">{{ t('شكراً لتسوقكم معنا!') }}</div>
        </div>
    </div>

    <!-- =========================================================================
         CONTAINER 2: EXECUTIVE A4 TAX INVOICE (#printableA4Area)
         Supports: watheeq_classic (default) | dctech_corporate | classic
         ========================================================================= -->
    @php
        $layoutStyle = (string) ($h['layout_style'] ?? 'watheeq_classic');
        $useModernLayout = in_array($layoutStyle, ['watheeq_classic', 'dctech_corporate'], true);
        $modernPartial = $layoutStyle === 'dctech_corporate' ? 'erp.partials.corporate_document' : 'erp.partials.watheeq_invoice';
    @endphp
    @if($useModernLayout)
        @php
            $corpLines = [];
            $productIds = $items->pluck('product_id')->filter()->unique()->values()->all();
            $productMap = !empty($productIds) && \Illuminate\Support\Facades\Schema::hasTable('products')
                ? \Illuminate\Support\Facades\DB::table('products')->whereIn('id', $productIds)->get()->keyBy('id')
                : collect();
            foreach ($items as $it) {
                $prod = !empty($it->product_id) ? ($productMap[$it->product_id] ?? null) : null;
                $rawProdImg = $prod->image ?? ($prod->image_url ?? ($prod->photo ?? ''));
                $prodImgUrl = null;
                if (trim((string) $rawProdImg) !== '') {
                    $s = trim((string) $rawProdImg);
                    $prodImgUrl = preg_match('/^(https?:\/\/|\/|data:image\/)/i', $s) ? $s : '/storage/' . ltrim($s, '/');
                }
                $qtyVal = (float) ($it->quantity ?? 0);
                $priceVal = (float) ($it->unit_price ?? ($it->price ?? 0));
                $discVal = (float) ($it->discount_amount ?? 0);
                $lineNet = (float) ($it->subtotal ?? ($it->net_total ?? max(0, ($qtyVal * $priceVal) - $discVal)));
                $lineTax = (float) ($it->tax_amount ?? ($it->tax ?? 0));
                $lineTot = (float) ($it->total ?? ($lineNet + $lineTax));
                $corpLines[] = [
                    'code' => (string) ($it->product_code ?? ($prod->code ?? ($prod->sku ?? ''))),
                    'name' => (string) ($it->product_name ?? ($it->item_name ?? ($prod->name ?? ''))),
                    'description' => (string) ($it->description ?? ($it->notes ?? '')),
                    'unit' => (string) ($it->unit ?? ($prod->unit ?? '')),
                    'image' => $prodImgUrl,
                    'qty' => $qtyVal,
                    'price' => $priceVal,
                    'discount' => $discVal,
                    'discount_pct' => (float) ($it->discount_pct ?? 0),
                    'net' => $lineNet,
                    'tax' => $lineTax,
                    'tax_rate' => (float) ($it->tax_rate ?? $effectiveTaxRate),
                    'total' => $lineTot,
                ];
            }
            $corpPaid = $isVoidedPrint ? 0.0 : (float) ($invoice->paid_amount ?? (($invoice->payment_method ?? '') === 'cash' ? ($invoice->grand_total ?? 0) : 0));
            $corpGrandTotal = (float) ($invoice->grand_total ?? 0);
            $corpBalance = $isVoidedPrint ? 0.0 : max(0.0, $corpGrandTotal - $corpPaid);
            if ($isVoidedPrint) {
                $corpStatus = t('ملغاة / معكوسة (VOID)');
            } elseif (round($corpBalance, 3) == 0.0) {
                $corpStatus = t('مدفوعة');
            } elseif ($corpPaid > 0.0005) {
                $corpStatus = t('مدفوعة جزئياً');
            } else {
                $corpStatus = t('مستحقة');
            }
            $contactObj = !empty($invoice->contact_id) && \Illuminate\Support\Facades\Schema::hasTable('contacts')
                ? \Illuminate\Support\Facades\DB::table('contacts')->where('id', $invoice->contact_id)->first()
                : null;
        @endphp
        <div id="printableA4Area" class="{{ $isThermal ? 'hidden ' : '' }}bg-white rounded-xl sm:rounded-2xl border border-gray-200 shadow-sm p-4 sm:p-8 print:p-0 print:border-0 print:shadow-none max-w-4xl mx-auto">
            @include($modernPartial, [
                'docKind' => $isPurchaseDoc ? 'purchase' : 'invoice',
                'docNumber' => $invoice->invoice_no,
                'docDate' => $invoice->date,
                'docDueDate' => $invoice->due_date ?? $invoice->date,
                'docTime' => $invoiceCreatedTime,
                'docTitle' => $docTitleA4,
                'isVoided' => $isVoidedPrint,
                'voidReason' => (string) ($invoice->reversal_reason ?? ''),
                'customer' => [
                    'name' => $invoice->contact_name ?: ($contactObj->name ?? t('عميل نقدي')),
                    'company' => (string) ($contactObj->company_name ?? ''),
                    'address' => (string) ($contactObj->address ?? ($invoice->contact_address ?? '')),
                    'email' => (string) ($contactObj->email ?? ''),
                    'phone' => (string) ($contactObj->phone ?? ($invoice->contact_phone ?? '')),
                    'tax_number' => (string) ($contactObj->tax_number ?? ($invoice->contact_tax_number ?? '')),
                    'code' => (string) ($contactObj->code ?? ''),
                ],
                'lines' => $corpLines,
                'subtotal' => $invSubtotalNum,
                'discountTotal' => $invDiscountNum,
                'taxTotal' => $invTaxNum,
                'taxRateLabel' => $fmtTaxRate,
                'grandTotal' => (float) ($invoice->grand_total ?? 0),
                'paidAmount' => $corpPaid,
                'balanceDue' => $corpBalance,
                'statusLabel' => $corpStatus,
                'paymentLabel' => $paymentMethodLabel,
                'qrImageSrc' => $qrImageSrc,
                'jofotaraUuid' => $invoice->jofotara_uuid ?? null,
                'tenant' => $tenant,
                'tpl' => $tpl,
                'renderedHeader' => $renderedHeader ?? '',
                'renderedNotes' => $finalTerms,
                'currency' => $currency,
                'issuerName' => $customData['cashier_name'] ?? (session('active_user_name') ?: null),
            ])
        </div>
    @else
    <div id="printableA4Area" class="{{ $isThermal ? 'hidden ' : '' }}relative bg-white rounded-2xl border border-gray-200 shadow-sm p-8 space-y-5 max-w-4xl mx-auto overflow-hidden" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

        <!-- QA-012: VOID / REVERSED Watermark & Banner INSIDE Printable Container -->
        @if($isVoidedPrint)
            <div class="pointer-events-none select-none absolute inset-0 flex items-center justify-center z-10">
                <span class="text-6xl font-black tracking-widest text-rose-600/15 border-8 border-rose-600/20 px-8 py-3 rounded-2xl uppercase -rotate-12">VOID / REVERSED</span>
            </div>
            <div class="relative z-20 p-3 rounded-xl border-2 border-rose-600 bg-rose-50 text-rose-800 text-center font-black text-sm print-avoid-break">
                {{ t('فاتورة ملغاة / معكوسة (VOID / REVERSED)') }}
                @if(!empty($invoice->reversal_reason))
                    <span class="block text-xs font-bold mt-0.5">{{ t('السبب:') }} {{ $invoice->reversal_reason }}</span>
                @endif
            </div>
        @endif

        <!-- Custom Header Banner (from خيارات الطباعة → الترويسة) -->
        @if(!empty($renderedHeader) && trim($renderedHeader) !== trim($companyDisplayName) && trim($renderedHeader) !== trim((string) ($tenant->name ?? '')))
            <div class="text-center pb-2 border-b text-xs font-bold" style="color: {{ $accent }}; border-color: {{ $accent }}33">
                {!! nl2br(e($renderedHeader)) !!}
            </div>
        @endif

        <!-- Header (Mandatory ISTD Legal Identity Always Present) -->
        <div class="pb-4 flex justify-between items-start gap-4 print-avoid-break" style="border-bottom: 2px solid {{ $accent }}">
            <div class="flex items-start gap-3">
                @if($tenantLogoSrc)
                    <img src="{{ $tenantLogoSrc }}" alt="{{ $companyDisplayName }}" class="h-16 w-auto max-w-[130px] object-contain shrink-0">
                @endif
                <div>
                    <h1 class="text-2xl font-black" style="color: {{ $accent }}">{{ $companyDisplayName }}</h1>
                    @if(app()->getLocale() !== 'en' && !empty($tenant->name_en))
                        <p class="text-xs text-slate-600 font-medium">{{ $tenant->name_en }}</p>
                    @endif
                    <div class="text-[11px] text-slate-600 mt-2 space-y-0.5">
                        @if(!empty($tenant->tax_number))
                            <div>{{ t('الرقم الضريبي الموحد:') }} <span class="font-bold font-mono text-gray-900 bidi-ltr">{{ $tenant->tax_number }}</span></div>
                        @endif
                        @if(!empty($tenant->commercial_record))
                            <div>{{ t('السجل التجاري:') }} <span class="font-bold font-mono text-gray-900 bidi-ltr">{{ $tenant->commercial_record }}</span></div>
                        @endif
                        @if(!empty($h['address']) || !empty($tenant->address))
                            <div>{{ t('العنوان:') }} <span class="text-gray-800">{{ $tenant->address ?? t('عمان - المملكة الأردنية الهاشمية') }}</span></div>
                        @endif
                        @if(!empty($h['phone']) || !empty($h['mobile']) || !empty($tenant->phone))
                            <div>{{ t('هاتف:') }} <span class="font-mono text-gray-800 bidi-ltr">{{ $tenant->phone ?? '-' }}</span></div>
                        @endif
                    </div>
                </div>
            </div>

            <div class="text-end shrink-0">
                <span class="px-3 py-1 text-white font-bold rounded text-xs block mb-2 text-center" style="background-color: {{ $accent }}">
                    {{ $docTitleA4 }}
                </span>
                <div class="font-mono text-xs space-y-1">
                    <div>{{ t('رقم الفاتورة:') }} <span class="font-bold text-gray-900 bidi-ltr">{{ $invoice->invoice_no }}</span></div>
                    <div>{{ t('تاريخ الإصدار:') }} <span class="text-gray-800 bidi-ltr">{{ $invoice->date }}</span></div>
                    @if(!empty($h['day']))
                        <div>{{ t('اليوم:') }} <span class="text-gray-800 font-sans">{{ \Carbon\Carbon::parse($invoice->date)->translatedFormat('l') }}</span></div>
                    @endif
                    @if(!empty($h['time']) && $invoiceCreatedTime !== '')
                        <div>{{ t('الوقت:') }} <span class="text-gray-800 bidi-ltr">{{ $invoiceCreatedTime }}</span></div>
                    @endif
                    <div>{{ t('طريقة الدفع:') }} <span class="font-bold font-sans text-gray-800">{{ $paymentMethodLabel }}</span></div>
                    @if(!empty($h['exchange_rate']))
                        <div>{{ t('العملة:') }} <span class="font-bold text-gray-800 bidi-ltr">{{ $currency }} (1.0000)</span></div>
                    @endif
                </div>
            </div>
        </div>

        <!-- Bill To Box (Mandatory Customer/Supplier Identification) -->
        <div class="bg-[#F8F9FA] rounded-xl border border-gray-200 grid grid-cols-2 gap-4 p-4 print-avoid-break">
            <div>
                <span class="text-slate-600 block text-[10px] font-bold">{{ $isPurchaseDoc ? t('اسم المورد / الطرف الثاني:') : t('اسم العميل / الطرف الثاني:') }}</span>
                <span class="font-bold text-sm text-gray-900">{{ $invoice->contact_name }}</span>
                @if(!empty($contact->code))
                    <span class="block text-[10px] font-mono text-slate-600">{{ $isPurchaseDoc ? t('رقم المورد:') : t('رقم العميل:') }} <span class="bidi-ltr">{{ $contact->code }}</span></span>
                @endif
                @if(!empty($contact->tax_id))
                    <span class="block text-[10px] font-mono text-slate-600">{{ $isPurchaseDoc ? t('الرقم الضريبي للمورد:') : t('الرقم الضريبي للعميل:') }} <span class="bidi-ltr">{{ $contact->tax_id }}</span></span>
                @endif
                @if(!empty($contact->phone))
                    <span class="block text-[10px] font-mono text-slate-600">{{ t('هاتف:') }} <span class="bidi-ltr">{{ $contact->phone }}</span></span>
                @endif
            </div>
            <div>
                <span class="text-slate-600 block text-[10px] font-bold">{{ t('حالة السداد:') }}</span>
                @if($isVoidedPrint)
                    <span class="font-black text-xs text-rose-800 bg-rose-100 border border-rose-300 px-2.5 py-0.5 rounded-full inline-block mt-0.5">
                        {{ t('فاتورة ملغاة / معكوسة (VOID)') }}
                    </span>
                @elseif(($invoice->status ?? '') === 'paid')
                    <span class="font-bold text-xs text-emerald-800 bg-emerald-100 px-2.5 py-0.5 rounded-full inline-block mt-0.5">
                        {{ t('مدفوعة بالكامل') }}
                    </span>
                @elseif(($invoice->status ?? '') === 'partial')
                    <span class="font-bold text-xs text-sky-800 bg-sky-100 px-2.5 py-0.5 rounded-full inline-block mt-0.5">
                        {{ t('مدفوعة جزئياً') }}
                    </span>
                @else
                    <span class="font-bold text-xs text-amber-800 bg-amber-100 px-2.5 py-0.5 rounded-full inline-block mt-0.5">
                        {{ t('غير مدفوعة') }}
                    </span>
                @endif
                @if(!empty($customData['cashier_name']))
                    <span class="block text-[10px] text-slate-600 mt-1">{{ t('الكاشير:') }} <strong class="text-gray-800">{{ $customData['cashier_name'] }}</strong></span>
                @endif
            </div>
        </div>

        <!-- Line Items (Columns controlled by خيارات الطباعة → المحتوى) -->
        <div class="overflow-x-auto">
            <table class="w-full text-start border">
                <thead class="text-white font-bold text-[11px]" style="background-color: {{ $accent }}">
                    <tr>
                        @if($showRowNo)<th class="py-2.5 px-3 text-center w-10">#</th>@endif
                        @if($showItemNo)<th class="py-2.5 px-3 font-mono w-24">{{ t('الرقم') }}</th>@endif
                        @if($showName)<th class="py-2.5 px-3">{{ t('اسم الصنف والمواصفات') }}</th>@endif
                        @if($showUnit)<th class="py-2.5 px-3 text-center w-20">{{ t('الوحدة') }}</th>@endif
                        @if($showQty)<th class="py-2.5 px-3 text-center w-20">{{ t('الكمية') }}</th>@endif
                        @if($showPrice)<th class="py-2.5 px-3 text-end font-mono w-24">{{ t('السعر الفردي') }}</th>@endif
                        @if($showDisc)<th class="py-2.5 px-3 text-end font-mono w-20">{{ t('الخصم') }}</th>@endif
                        @if($showNet)<th class="py-2.5 px-3 text-end font-mono w-24">{{ t('المجموع الصافي') }}</th>@endif
                        @if($showTax)<th class="py-2.5 px-3 text-end font-mono w-24">{{ t('قيمة الضريبة') }}</th>@endif
                        @if($showTotal)<th class="py-2.5 px-3 text-end font-mono w-28">{{ t('الإجمالي مع الضريبة') }}</th>@endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($items as $idx => $item)
                        @php
                            $lineNet = round(((float) $item->quantity * (float) $item->unit_price) - (float) ($item->discount ?? 0), 3);
                        @endphp
                        <tr>
                            @if($showRowNo)<td class="py-2 px-3 text-center font-mono text-slate-600">{{ $idx + 1 }}</td>@endif
                            @if($showItemNo)<td class="py-2 px-3 font-mono text-slate-700"><span class="bidi-ltr">{{ $item->item_code ?? '-' }}</span></td>@endif
                            @if($showName)<td class="py-2 px-3 font-bold text-gray-900">{{ $item->item_name }}</td>@endif
                            @if($showUnit)<td class="py-2 px-3 text-center text-slate-700">{{ $item->unit }}</td>@endif
                            @if($showQty)<td class="py-2 px-3 text-center font-mono font-bold">{{ rtrim(rtrim(number_format((float) $item->quantity, 3, '.', ''), '0'), '.') }}</td>@endif
                            @if($showPrice)<td class="py-2 px-3 text-end font-mono"><span class="bidi-ltr">{{ number_format((float) $item->unit_price, 3) }}</span></td>@endif
                            @if($showDisc)<td class="py-2 px-3 text-end font-mono"><span class="bidi-ltr">{{ number_format((float) ($item->discount ?? 0), 3) }}</span></td>@endif
                            @if($showNet)<td class="py-2 px-3 text-end font-mono font-bold text-gray-900"><span class="bidi-ltr">{{ number_format($lineNet, 3) }}</span></td>@endif
                            @if($showTax)<td class="py-2 px-3 text-end font-mono"><span class="bidi-ltr">{{ number_format((float) ($item->tax ?? 0), 3) }}</span></td>@endif
                            @if($showTotal)<td class="py-2 px-3 text-end font-mono font-black" style="color: {{ $accent }}"><span class="bidi-ltr">{{ number_format((float) $item->total, 3) }}</span></td>@endif
                        </tr>
                    @empty
                        <tr>
                            @if($showRowNo)<td class="py-2 px-3 text-center font-mono text-slate-600">1</td>@endif
                            @if($showItemNo)<td class="py-2 px-3 font-mono text-slate-700">-</td>@endif
                            @if($showName)<td class="py-2 px-3 font-bold text-gray-900">{{ t('مشتريات وبضائع تجارية معتمدة') }}</td>@endif
                            @if($showUnit)<td class="py-2 px-3 text-center text-slate-700">{{ t('دفعة') }}</td>@endif
                            @if($showQty)<td class="py-2 px-3 text-center font-mono font-bold">1</td>@endif
                            @if($showPrice)<td class="py-2 px-3 text-end font-mono"><span class="bidi-ltr">{{ number_format($invSubtotalNum, 3) }}</span></td>@endif
                            @if($showDisc)<td class="py-2 px-3 text-end font-mono"><span class="bidi-ltr">0.000</span></td>@endif
                            @if($showNet)<td class="py-2 px-3 text-end font-mono font-bold text-gray-900"><span class="bidi-ltr">{{ number_format($invSubtotalNum, 3) }}</span></td>@endif
                            @if($showTax)<td class="py-2 px-3 text-end font-mono"><span class="bidi-ltr">{{ number_format($invTaxNum, 3) }}</span></td>@endif
                            @if($showTotal)<td class="py-2 px-3 text-end font-mono font-black" style="color: {{ $accent }}"><span class="bidi-ltr">{{ number_format((float) $invoice->grand_total, 3) }}</span></td>@endif
                        </tr>
                    @endforelse
                </tbody>
                @if(!empty($c['total_quantities']))
                    <tfoot class="bg-gray-50 border-t font-bold text-[11px]">
                        <tr>
                            <td colspan="{{ max(1, $colCount) }}" class="py-2 px-3">
                                {{ t('مجموع الكميات:') }} <span class="font-mono font-black">{{ rtrim(rtrim(number_format((float) $totalQty, 3, '.', ''), '0'), '.') }}</span>
                            </td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>

        <!-- Totals & JoFotara QR Section -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 items-center py-4 border-t border-b print-totals print-avoid-break">
            @if(!empty($f['qr_tlv']) || empty($f))
                <div class="p-3 bg-[#F8F9FA] rounded-xl border border-[#CED4DA] flex items-center gap-4 print-qr-block print-avoid-break">
                    @if($qrImageSrc)
                        <img src="{{ $qrImageSrc }}" alt="JoFotara QR" class="w-24 h-24 border p-1 rounded bg-white shadow-sm shrink-0">
                    @else
                        <div class="w-24 h-24 border border-dashed border-gray-300 rounded flex items-center justify-center text-[10px] text-slate-600 text-center p-1 shrink-0">
                            {{ t('رمز الاستجابة السريع (JoFotara QR)') }}
                        </div>
                    @endif
                    <div class="space-y-1 text-[11px] text-gray-700 min-w-0">
                        <span class="inline-block px-2 py-0.5 rounded text-[10px] font-bold text-white" style="background-color: {{ $accent }}">
                            {{ t('نظام الفوترة الوطني الأردني (JoFotara - ISTD)') }}
                        </span>
                        @if(!empty($invoice->jofotara_uuid))
                            <div class="font-mono text-[10px] text-slate-600 break-all">
                                UUID: <span class="font-bold text-gray-900 select-all bidi-ltr">{{ $invoice->jofotara_uuid }}</span>
                            </div>
                            <div class="text-[10px] text-slate-600">
                                {{ t('امسح الرمز عبر تطبيق') }} <strong class="text-gray-800">{{ t('سند (Sanad)') }}</strong> {{ t('أو بوابة الضريبة للتحقق من اعتماد الفاتورة.') }}
                            </div>
                        @else
                            <div class="text-[10px] font-bold text-amber-800">
                                {{ t('لم تُرسل هذه الفاتورة إلى الفوترة الوطنية بعد.') }}
                            </div>
                            <div class="text-[10px] text-slate-600">{{ t('رمز QR تعريفي محلي — لا يحتوي على اعتماد ضريبي رسمي بعد.') }}</div>
                        @endif
                    </div>
                </div>
            @else
                <div></div>
            @endif

            <!-- Totals Summary Grid -->
            <div class="w-full bg-[#F8F9FA] p-4 rounded-xl border border-[#CED4DA] space-y-2 text-xs">
                <div class="flex justify-between gap-2">
                    <span class="text-slate-600">{{ t('المجموع قبل الضريبة:') }}</span>
                    <span class="font-mono font-bold text-gray-900 bidi-ltr">{{ number_format($invSubtotalNum, 3) }} {{ $currency }}</span>
                </div>
                @if($invDiscountNum > 0.0005)
                    <div class="flex justify-between gap-2">
                        <span class="text-slate-600">{{ t('الخصم:') }}</span>
                        <span class="font-mono font-bold text-rose-700 bidi-ltr">-{{ number_format($invDiscountNum, 3) }} {{ $currency }}</span>
                    </div>
                @endif
                <div class="flex justify-between gap-2">
                    <span class="text-slate-600">{{ t('ضريبة المبيعات العامة (') }}{{ $fmtTaxRate }}%):</span>
                    <span class="font-mono font-bold bidi-ltr" style="color: {{ $accent }}">{{ number_format($invTaxNum, 3) }} {{ $currency }}</span>
                </div>
                <div class="border-t border-[#CED4DA] pt-2 flex justify-between items-center gap-2 text-sm font-black">
                    <span class="text-gray-900">{{ t('الإجمالي النهائي المستحق:') }}</span>
                    <span class="font-mono text-base bidi-ltr" style="color: {{ $accent }}">{{ number_format((float) $invoice->grand_total, 3) }} {{ $currency }}</span>
                </div>
                @if(!empty($f['spell_out_amount']) && !empty($amountInWords))
                    <div class="border-t pt-2 text-[11px] font-bold text-gray-800">
                        {{ $amountInWords }}
                    </div>
                @endif
                @if(!empty($f['current_balance']) && $contact)
                    <div class="border-t pt-1.5 flex justify-between gap-2 text-[11px] text-slate-600">
                        <span>{{ $isPurchaseDoc ? t('الرصيد الحالي للمورد:') : t('الرصيد الحالي للعميل:') }}</span>
                        <span class="font-mono font-bold text-gray-900 bidi-ltr">{{ number_format((float) $contact->balance, 3) }} {{ $currency }}</span>
                    </div>
                @endif
            </div>
        </div>

        <!-- Signatures & Prepared By (from خيارات الطباعة → التذييل) -->
        @if(!empty($f['employee_signature']) || !empty($f['receiver_name_signature']) || !empty($f['user']))
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 pt-3 text-[11px] text-gray-700 print-signatures print-avoid-break">
                @if(!empty($f['user']))
                    <div class="border rounded-lg p-3 bg-gray-50/70">
                        <span class="text-slate-600 block text-[10px]">{{ t('أُعدّت بواسطة المستخدم:') }}</span>
                        <span class="font-bold text-gray-900">{{ $currentUser->name ?? t('المدير العام') }}</span>
                    </div>
                @endif
                @if(!empty($f['employee_signature']))
                    <div class="border rounded-lg p-3 text-center">
                        <span class="text-slate-600 block font-bold mb-6">{{ t('توقيع الموظف / المحاسب') }}</span>
                        <div class="border-t border-dashed border-gray-400 pt-1 text-[10px] text-slate-600">{{ t('الاسم والتوقيع') }}</div>
                    </div>
                @endif
                @if(!empty($f['receiver_name_signature']))
                    <div class="border rounded-lg p-3 text-center">
                        <span class="text-slate-600 block font-bold mb-6">{{ t('اسم وتوقيع المستلم') }}</span>
                        <div class="border-t border-dashed border-gray-400 pt-1 text-[10px] text-slate-600">{{ t('الاسم والتوقيع') }}</div>
                    </div>
                @endif
            </div>
        @endif

        <!-- Invoice Terms & Custom Footer Notes -->
        @if(!empty($f['notes']) || empty($f))
            <div class="border-t pt-4 text-[11px] text-slate-600 leading-relaxed {{ $footerAlignClass }} print-avoid-break">
                <p class="font-bold text-gray-800 mb-1">{{ t('الشروط والأحكام:') }}</p>
                <p>{!! nl2br(e($finalTerms)) !!}</p>
            </div>
        @endif

    </div>
    @endif

</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var params = new URLSearchParams(window.location.search);
    if (params.get('autoprint') === '1') {
        var useThermal = params.get('format') === 'thermal' || (params.get('format') === null && @json($isThermal));
        setTimeout(function() {
            if (typeof window.watheeqPrint === 'function') {
                window.watheeqPrint(useThermal ? 'printableThermalArea' : 'printableA4Area', useThermal ? 'thermal' : 'a4');
            }
        }, 250);
    }
});
</script>
@endsection
