@extends('layouts.app')

@section('title', t('معاينة وطباعة الفاتورة | وثيق ERP'))

@section('content')
@php
    $tpl = $printTemplate ?? \App\Services\Platform\PrintTemplateService::forDocument('sales_invoice');
    $h = (array) ($tpl->header_fields ?? []);
    $c = (array) ($tpl->content_fields ?? []);
    $f = (array) ($tpl->footer_fields ?? []);
    $accent = $tpl->header_color ?? '#1F2E4A';
    $currency = $tenant->currency ?? 'JOD';
    $fmtTaxRate = rtrim(rtrim(number_format((float) ($tenant->tax_rate ?? 16), 2, '.', ''), '0'), '.');
    $companyDisplayName = (app()->getLocale() === 'en' && !empty($tenant->name_en)) ? $tenant->name_en : ($tenant->name ?? t('وثيق لإدارة الأعمال'));
    $isSmall = !empty($h['small_print_size']);
    $footerAlignClass = !empty($f['align_center']) ? 'text-center' : (!empty($f['align_left']) ? 'text-end' : 'text-start');
    $totalQty = $items->sum('quantity') ?: 1;
    $isPurchaseDoc = in_array($invoice->type ?? 'sale', ['purchase', 'return_purchase'], true);
    $paymentLabels = [
        'cash' => t('نقداً'),
        'card' => t('بطاقة / فيزا'),
        'cheque' => t('شيك'),
        'bank_transfer' => t('تحويل بنكي'),
        'credit' => t('آجل'),
    ];
    $effectivePaymentMethod = (($invoice->settlement_type ?? null) === 'bank_transfer')
        ? 'bank_transfer'
        : ($invoice->payment_method ?? 'credit');
    $paymentMethodLabel = $paymentLabels[$effectivePaymentMethod] ?? t('آجل');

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
@endphp
<div class="space-y-4 font-sans {{ $isSmall ? 'text-[10px]' : 'text-xs' }}" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

    <!-- Action Bar -->
    <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm flex flex-wrap justify-between items-center gap-2 no-print">
        <div class="flex items-center gap-3">
            <span class="font-bold text-gray-800 text-sm">{{ t('معاينة المستند الضريبي:') }}</span>
            <span class="font-mono font-bold text-base" style="color: {{ $accent }}">{{ $invoice->invoice_no }}</span>
        </div>
        @php
            $isThermal = request()->query('format') === 'thermal';
        @endphp
        <div class="flex gap-2 flex-wrap">
            <button type="button" onclick="watheeqPrint('printableA4Area', 'a4')" class="px-5 py-2 text-white rounded-lg font-bold shadow-sm transition" style="background-color: {{ $accent }}">
                {{ t('طباعة الفاتورة (A4)') }}
            </button>
            <button type="button" onclick="watheeqPrint('printableA4Area', 'thermal')" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg font-bold shadow-sm transition">
                {{ t('طباعة حراري (80mm)') }}
            </button>
            <a href="{{ route('erp.settings.print_options', ['type' => $docType ?? 'sales_invoice']) }}" class="px-4 py-2 bg-amber-50 hover:bg-amber-100 text-amber-900 rounded-lg font-bold border border-amber-300 transition">
                {{ t('تخصيص خيارات الطباعة') }}
            </a>
            @php
                $canAccounting = isset($hasModule) && is_callable($hasModule) ? $hasModule('accounting') : true;
            @endphp
            @if($canAccounting)
                <a href="{{ route('erp.invoices') }}" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg font-bold border transition">
                    {{ t('رجوع لقائمة الفواتير') }}
                </a>
            @else
                <a href="{{ route('erp.pos') }}" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg font-bold border transition">
                    {{ t('رجوع لشاشة الكاشير') }}
                </a>
            @endif
        </div>
    </div>

    <!-- Official Printable Invoice Document (A4 or 80mm Thermal, Driven 100% by Print Options) -->
    @php
        $isVoidedPrint = !empty($invoice->reversed_at) || in_array($invoice->status ?? '', ['reversed', 'cancelled', 'void'], true);
    @endphp
    @if($isVoidedPrint)
        <div class="max-w-4xl mx-auto p-3 rounded-xl border-2 border-rose-600 bg-rose-50 text-rose-800 text-center font-black text-sm">
            {{ t('فاتورة ملغاة / معكوسة (VOID / REVERSED)') }}
            @if(!empty($invoice->reversal_reason))
                <span class="block text-xs font-bold mt-0.5">{{ t('السبب:') }} {{ $invoice->reversal_reason }}</span>
            @endif
        </div>
    @endif
    @if($isThermal)
    <div id="printableA4Area" class="bg-white text-gray-900 border border-gray-300 shadow-sm p-4 max-w-[310px] mx-auto font-sans text-[11px] leading-snug space-y-2.5">
        <div class="text-center border-b border-dashed border-gray-400 pb-2.5 space-y-0.5">
            <div class="text-base font-black text-gray-900">{{ $companyDisplayName }}</div>
            @if(!empty($tenant->tax_number))
                <div class="text-[10px] font-mono text-gray-700">{{ t('الرقم الضريبي:') }} {{ $tenant->tax_number }}</div>
            @endif
            @if(!empty($tenant->phone))
                <div class="text-[10px] font-mono text-gray-700">{{ t('هاتف:') }} {{ $tenant->phone }}</div>
            @endif
            <div class="pt-1 text-[11px] font-black uppercase tracking-wide border-t border-dotted border-gray-300 mt-1">
                {{ $invoice->type === 'sale' ? t('فاتورة مبيعات ضريبية') : ($invoice->type === 'purchase' ? t('فاتورة مشتريات') : t('إشعار دائن / مردود')) }}
            </div>
        </div>

        <div class="text-[10px] space-y-0.5 border-b border-dashed border-gray-400 pb-2 font-mono">
            <div class="flex justify-between"><span>{{ t('رقم الفاتورة:') }}</span><strong>{{ $invoice->invoice_no }}</strong></div>
            <div class="flex justify-between"><span>{{ t('التاريخ:') }}</span><span>{{ $invoice->date }} {{ now()->format('H:i') }}</span></div>
            <div class="flex justify-between"><span>{{ $isPurchaseDoc ? t('المورد:') : t('العميل:') }}</span><span class="font-sans font-bold">{{ $invoice->contact_name }}</span></div>
            <div class="flex justify-between"><span>{{ t('الدفع:') }}</span><span class="font-sans font-bold">{{ $paymentMethodLabel }}</span></div>
        </div>

        <table class="w-full text-start text-[10px] border-b border-dashed border-gray-400">
            <thead>
                <tr class="border-b border-gray-400 font-black text-gray-900">
                    <th class="py-1">{{ t('الصنف') }}</th>
                    <th class="py-1 text-center">{{ t('ك') }}</th>
                    <th class="py-1 text-end font-mono">{{ t('السعر') }}</th>
                    <th class="py-1 text-end font-mono">{{ t('الإجمالي') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-dotted divide-gray-300">
                @forelse($items as $item)
                    <tr>
                        <td class="py-1.5 font-bold text-gray-900">{{ $item->item_name }}</td>
                        <td class="py-1.5 text-center font-mono">{{ rtrim(rtrim(number_format((float) $item->quantity, 3, '.', ''), '0'), '.') }}</td>
                        <td class="py-1.5 text-end font-mono">{{ number_format($item->unit_price, 3) }}</td>
                        <td class="py-1.5 text-end font-mono font-bold">{{ number_format($item->total, 3) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td class="py-1.5 font-bold">{{ t('مبيعات عامة') }}</td>
                        <td class="py-1.5 text-center font-mono">1</td>
                        <td class="py-1.5 text-end font-mono">{{ number_format($invoice->subtotal, 3) }}</td>
                        <td class="py-1.5 text-end font-mono font-bold">{{ number_format($invoice->grand_total, 3) }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        <div class="space-y-1 text-[11px] border-b border-dashed border-gray-400 pb-2">
            <div class="flex justify-between">
                <span>{{ t('المجموع قبل الضريبة:') }}</span>
                <span class="font-mono">{{ number_format($invoice->subtotal, 3) }} {{ $currency }}</span>
            </div>
            <div class="flex justify-between">
                <span>{{ t('ضريبة المبيعات العامة (') }}{{ $fmtTaxRate }}%):</span>
                <span class="font-mono">{{ number_format($invoice->tax_total, 3) }} {{ $currency }}</span>
            </div>
            <div class="flex justify-between text-sm font-black border-t border-gray-400 pt-1.5">
                <span>{{ t('الإجمالي النهائي:') }}</span>
                <span class="font-mono">{{ number_format($invoice->grand_total, 3) }} {{ $currency }}</span>
            </div>
        </div>

        <div class="text-center space-y-1.5 pt-1">
            @if(!empty($invoice->jofotara_qr))
                <img src="{{ $invoice->jofotara_qr }}" alt="JoFotara QR" class="w-24 h-24 mx-auto border p-1 bg-white">
                @if(!empty($invoice->jofotara_uuid))
                    <div class="font-mono text-[9px] text-gray-600 break-all">{{ $invoice->jofotara_uuid }}</div>
                @endif
            @endif
            <div class="text-[10px] font-bold text-gray-700 pt-1">{{ t('شكراً لتسوقكم معنا!') }}</div>
        </div>
    </div>
    @else
    <div id="printableA4Area" class="bg-white rounded-2xl border border-gray-200 shadow-sm p-8 space-y-5 max-w-4xl mx-auto">

        <!-- Custom Header Banner (from خيارات الطباعة → الترويسة) -->
        @if(!empty($renderedHeader) && trim($renderedHeader) !== trim($companyDisplayName) && trim($renderedHeader) !== trim((string) ($tenant->name ?? '')))
            <div class="text-center pb-2 border-b text-xs font-bold" style="color: {{ $accent }}; border-color: {{ $accent }}33">
                {!! nl2br(e($renderedHeader)) !!}
            </div>
        @endif

        <!-- Header (Mandatory ISTD Legal Identity Always Present) -->
        <div class="pb-4 flex {{ $isThermal ? 'flex-col gap-3' : 'justify-between items-start gap-4' }}" style="border-bottom: 2px solid {{ $accent }}">
            <div>
                <h1 class="text-2xl font-black" style="color: {{ $accent }}">{{ $companyDisplayName }}</h1>
                @if(app()->getLocale() !== 'en' && !empty($tenant->name_en))
                    <p class="text-xs text-gray-600 font-medium">{{ $tenant->name_en }}</p>
                @endif
                <div class="text-[11px] text-gray-500 mt-2 space-y-0.5">
                    @if(!empty($tenant->tax_number))
                        <div>{{ t('الرقم الضريبي الموحد:') }} <span class="font-bold font-mono text-gray-800">{{ $tenant->tax_number }}</span></div>
                    @endif
                    @if(!empty($tenant->commercial_record))
                        <div>{{ t('السجل التجاري:') }} <span class="font-bold font-mono text-gray-800">{{ $tenant->commercial_record }}</span></div>
                    @endif
                    @if(!empty($h['address']) || !empty($tenant->address))
                        <div>{{ t('العنوان:') }} <span class="text-gray-700">{{ $tenant->address ?? t('عمان - المملكة الأردنية الهاشمية') }}</span></div>
                    @endif
                    @if(!empty($h['phone']) || !empty($h['mobile']) || !empty($tenant->phone))
                        <div>{{ t('هاتف:') }} <span class="font-mono text-gray-700">{{ $tenant->phone ?? '-' }}</span></div>
                    @endif
                </div>
            </div>

            <div class="text-end">
                <span class="px-3 py-1 text-white font-bold rounded text-xs block mb-2 text-center" style="background-color: {{ $accent }}">
                    {{ $invoice->type === 'sale' ? t('فاتورة مبيعات ضريبية') : ($invoice->type === 'purchase' ? t('فاتورة مشتريات وتوريد') : t('إشعار / مردود فاتورة')) }}
                </span>
                <div class="font-mono text-xs space-y-1">
                    <div>{{ t('رقم الفاتورة:') }} <span class="font-bold text-gray-900">{{ $invoice->invoice_no }}</span></div>
                    <div>{{ t('تاريخ الإصدار:') }} <span class="text-gray-700">{{ $invoice->date }}</span></div>
                    @if(!empty($h['day']))
                        <div>{{ t('اليوم:') }} <span class="text-gray-700">{{ \Carbon\Carbon::parse($invoice->date)->translatedFormat('l') }}</span></div>
                    @endif
                    @if(!empty($h['time']))
                        <div>{{ t('الوقت:') }} <span class="text-gray-700">{{ now()->format('H:i') }}</span></div>
                    @endif
                    <div>{{ t('طريقة الدفع:') }} <span class="font-bold text-gray-800">{{ $paymentMethodLabel }}</span></div>
                    @if(!empty($h['exchange_rate']))
                        <div>{{ t('العملة:') }} <span class="font-bold text-gray-800">{{ $currency }} (1.0000)</span></div>
                    @endif
                </div>
            </div>
        </div>

        <!-- Bill To Box (Mandatory Customer/Supplier Identification) -->
        <div class="bg-[#F8F9FA] rounded-xl border border-gray-200 grid {{ $isThermal ? 'grid-cols-1 gap-2 p-3' : 'grid-cols-2 gap-4 p-4' }}">
            <div>
                <span class="text-gray-500 block text-[10px] font-bold">{{ $isPurchaseDoc ? t('اسم المورد / الطرف الثاني:') : t('اسم العميل / الطرف الثاني:') }}</span>
                <span class="font-bold text-sm text-gray-900">{{ $invoice->contact_name }}</span>
                @if(!empty($contact->code))
                    <span class="block text-[10px] font-mono text-gray-500">{{ $isPurchaseDoc ? t('رقم المورد:') : t('رقم العميل:') }} {{ $contact->code }}</span>
                @endif
                @if(!empty($contact->tax_id))
                    <span class="block text-[10px] font-mono text-gray-500">{{ $isPurchaseDoc ? t('الرقم الضريبي للمورد:') : t('الرقم الضريبي للعميل:') }} {{ $contact->tax_id }}</span>
                @endif
            </div>
            <div>
                <span class="text-gray-500 block text-[10px] font-bold">{{ t('حالة السداد:') }}</span>
                <span class="font-bold font-mono text-xs {{ $invoice->status === 'paid' ? 'text-emerald-800 bg-emerald-100' : 'text-amber-800 bg-amber-100' }} px-2.5 py-0.5 rounded-full inline-block mt-0.5">
                    {{ $invoice->status === 'paid' ? t('مدفوعة بالكامل') : t('غير مدفوعة') }}
                </span>
            </div>
        </div>

        <!-- Line Items (Columns controlled by خيارات الطباعة → المحتوى) -->
        <div class="overflow-x-auto">
            <table class="w-full text-start border">
                <thead class="{{ $isThermal ? 'bg-gray-100 text-gray-900 font-bold text-[10px] border-t border-b border-gray-400' : 'text-white font-bold text-[11px]' }}" @if(!$isThermal) style="background-color: {{ $accent }}" @endif>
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
                            @if($showRowNo)<td class="py-2 px-3 text-center font-mono text-gray-400">{{ $idx + 1 }}</td>@endif
                            @if($showItemNo)<td class="py-2 px-3 font-mono text-gray-600">{{ $item->item_code ?? '-' }}</td>@endif
                            @if($showName)<td class="py-2 px-3 font-bold text-gray-900">{{ $item->item_name }}</td>@endif
                            @if($showUnit)<td class="py-2 px-3 text-center text-gray-600">{{ $item->unit }}</td>@endif
                            @if($showQty)<td class="py-2 px-3 text-center font-mono font-bold">{{ $item->quantity }}</td>@endif
                            @if($showPrice)<td class="py-2 px-3 text-end font-mono">{{ number_format($item->unit_price, 3) }}</td>@endif
                            @if($showDisc)<td class="py-2 px-3 text-end font-mono">{{ number_format((float) ($item->discount ?? 0), 3) }}</td>@endif
                            @if($showNet)<td class="py-2 px-3 text-end font-mono font-bold text-gray-900">{{ number_format($lineNet, 3) }}</td>@endif
                            @if($showTax)<td class="py-2 px-3 text-end font-mono">{{ number_format((float) ($item->tax ?? 0), 3) }}</td>@endif
                            @if($showTotal)<td class="py-2 px-3 text-end font-mono font-black" style="color: {{ $accent }}">{{ number_format($item->total, 3) }}</td>@endif
                        </tr>
                    @empty
                        <tr>
                            @if($showRowNo)<td class="py-2 px-3 text-center font-mono text-gray-400">1</td>@endif
                            @if($showItemNo)<td class="py-2 px-3 font-mono text-gray-600">-</td>@endif
                            @if($showName)<td class="py-2 px-3 font-bold text-gray-900">{{ t('مشتريات وبضائع تجارية معتمدة') }}</td>@endif
                            @if($showUnit)<td class="py-2 px-3 text-center text-gray-600">{{ t('دفعة') }}</td>@endif
                            @if($showQty)<td class="py-2 px-3 text-center font-mono font-bold">1</td>@endif
                            @if($showPrice)<td class="py-2 px-3 text-end font-mono">{{ number_format($invoice->subtotal, 3) }}</td>@endif
                            @if($showDisc)<td class="py-2 px-3 text-end font-mono">0.000</td>@endif
                            @if($showNet)<td class="py-2 px-3 text-end font-mono font-bold text-gray-900">{{ number_format($invoice->subtotal, 3) }}</td>@endif
                            @if($showTax)<td class="py-2 px-3 text-end font-mono">{{ number_format($invoice->tax_total, 3) }}</td>@endif
                            @if($showTotal)<td class="py-2 px-3 text-end font-mono font-black" style="color: {{ $accent }}">{{ number_format($invoice->grand_total, 3) }}</td>@endif
                        </tr>
                    @endforelse
                </tbody>
                @if(!empty($c['total_quantities']))
                    <tfoot class="bg-gray-50 border-t font-bold text-[11px]">
                        <tr>
                            <td colspan="{{ max(1, $colCount) }}" class="py-2 px-3">
                                {{ t('مجموع الكميات:') }} <span class="font-mono font-black">{{ $totalQty }}</span>
                            </td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>

        <!-- Totals & JoFotara QR Section -->
        <div class="grid grid-cols-1 {{ $isThermal ? 'gap-3 py-3' : 'md:grid-cols-2 gap-4 items-center py-4' }} border-t border-b">
            @if(!empty($f['qr_tlv']) || empty($f))
                <div class="p-3 bg-[#F8F9FA] rounded-xl border border-[#CED4DA] flex {{ $isThermal ? 'flex-col text-center gap-2' : 'items-center gap-4' }}">
                    @if(!empty($invoice->jofotara_qr))
                        <img src="{{ $invoice->jofotara_qr }}" alt="JoFotara QR" class="w-24 h-24 border p-1 rounded bg-white shadow-sm shrink-0">
                    @else
                        <div class="w-24 h-24 border border-dashed border-gray-300 rounded flex items-center justify-center text-[10px] text-gray-400 text-center p-1 shrink-0">
                            {{ t('رمز الاستجابة السريع (JoFotara QR)') }}
                        </div>
                    @endif
                    <div class="space-y-1 text-[11px] text-gray-700">
                        <span class="inline-block px-2 py-0.5 rounded text-[10px] font-bold text-white" style="background-color: {{ $accent }}">
                            {{ t('نظام الفوترة الوطني الأردني (JoFotara - ISTD)') }}
                        </span>
                        @if(!empty($invoice->jofotara_uuid))
                            <div class="font-mono text-[10px] text-gray-600">
                                UUID: <span class="font-bold text-gray-900 select-all">{{ $invoice->jofotara_uuid }}</span>
                            </div>
                            <div class="text-[10px] text-gray-500">
                                {{ t('امسح الرمز عبر تطبيق') }} <strong class="text-gray-800">{{ t('سند (Sanad)') }}</strong> {{ t('أو بوابة الضريبة للتحقق من اعتماد الفاتورة.') }}
                            </div>
                        @else
                            <div class="text-[10px] font-bold text-amber-700">
                                {{ t('لم تُرسل هذه الفاتورة إلى الفوترة الوطنية بعد.') }}
                            </div>
                            <div class="text-[10px] text-gray-500">{{ t('لا تحتوي هذه النسخة على رمز تحقق ضريبي معتمد.') }}</div>
                        @endif
                    </div>
                </div>
            @else
                <div></div>
            @endif

            <!-- Totals Summary Grid -->
            <div class="w-full bg-[#F8F9FA] p-4 rounded-xl border border-[#CED4DA] space-y-2 text-xs">
                <div class="flex justify-between">
                    <span class="text-gray-600">{{ t('المجموع قبل الضريبة:') }}</span>
                    <span class="font-mono font-bold text-gray-900">{{ number_format($invoice->subtotal, 3) }} {{ $currency }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-600">{{ t('ضريبة المبيعات العامة (') }}{{ $fmtTaxRate }}%):</span>
                    <span class="font-mono font-bold" dir="ltr" style="color: {{ $accent }}">{{ number_format($invoice->tax_total, 3) }} {{ $currency }}</span>
                </div>
                <div class="border-t border-[#CED4DA] pt-2 flex justify-between items-center text-sm font-black">
                    <span class="text-gray-900">{{ t('الإجمالي النهائي المستحق:') }}</span>
                    <span class="font-mono text-base" style="color: {{ $accent }}">{{ number_format($invoice->grand_total, 3) }} {{ $currency }}</span>
                </div>
                @if(!empty($f['spell_out_amount']) && !empty($amountInWords))
                    <div class="border-t pt-2 text-[11px] font-bold text-gray-700">
                        {{ $amountInWords }}
                    </div>
                @endif
                @if(!empty($f['current_balance']) && $contact)
                    <div class="border-t pt-1.5 flex justify-between text-[11px] text-gray-600">
                        <span>{{ $isPurchaseDoc ? t('الرصيد الحالي للمورد:') : t('الرصيد الحالي للعميل:') }}</span>
                        <span class="font-mono font-bold text-gray-900">{{ number_format((float) $contact->balance, 3) }} {{ $currency }}</span>
                    </div>
                @endif
            </div>
        </div>

        <!-- Signatures & Prepared By (from خيارات الطباعة → التذييل) -->
        @if(!empty($f['employee_signature']) || !empty($f['receiver_name_signature']) || !empty($f['user']))
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 pt-3 text-[11px] text-gray-700">
                @if(!empty($f['user']))
                    <div class="border rounded-lg p-3 bg-gray-50/70">
                        <span class="text-gray-400 block text-[10px]">{{ t('أُعدّت بواسطة المستخدم:') }}</span>
                        <span class="font-bold text-gray-900">{{ $currentUser->name ?? t('المدير العام') }}</span>
                    </div>
                @endif
                @if(!empty($f['employee_signature']))
                    <div class="border rounded-lg p-3 text-center">
                        <span class="text-gray-500 block font-bold mb-6">{{ t('توقيع الموظف / المحاسب') }}</span>
                        <div class="border-t border-dashed border-gray-400 pt-1 text-[10px] text-gray-400">{{ t('الاسم والتوقيع') }}</div>
                    </div>
                @endif
                @if(!empty($f['receiver_name_signature']))
                    <div class="border rounded-lg p-3 text-center">
                        <span class="text-gray-500 block font-bold mb-6">{{ t('اسم وتوقيع المستلم') }}</span>
                        <div class="border-t border-dashed border-gray-400 pt-1 text-[10px] text-gray-400">{{ t('الاسم والتوقيع') }}</div>
                    </div>
                @endif
            </div>
        @endif

        <!-- Invoice Terms & Custom Footer Notes -->
        @if(!empty($f['notes']) || empty($f))
            @php
                $fallbackTerms = t('البضاعة المباعة خاضعة للشروط والضمان وسياسة الاستبدال خلال 3 أيام بموجب الفاتورة الرسمية.');
                $finalTerms = !empty($renderedNotes) ? $renderedNotes : (!empty($tenant->invoice_notes) ? $tenant->invoice_notes : $fallbackTerms);
            @endphp
            <div class="border-t pt-4 text-[11px] text-gray-500 leading-relaxed {{ $footerAlignClass }}">
                <p class="font-bold text-gray-700 mb-1">{{ t('الشروط والأحكام:') }}</p>
                <p>{!! nl2br(e($finalTerms)) !!}</p>
            </div>
        @endif

    </div>
    @endif

</div>
@endsection
