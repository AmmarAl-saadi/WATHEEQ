@extends('layouts.app')

@section('title', 'فواتير المبيعات والمشتريات | وثيق ERP')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 bg-white p-4 rounded-xl border border-gray-200 shadow-sm no-print">
        <div>
            <h2 class="text-xl font-bold text-[#1F2E4A]">{{ t('فواتير المبيعات والمشتريات الرسمية') }}</h2>
            <p class="text-xs text-gray-500">{{ t('إصدار الفواتير الضريبية، السداد، ودعم الطباعة المباشرة على A4 أو طابعات الرول الحرارية (80mm)') }}</p>
        </div>
        <div class="flex gap-2 flex-wrap">
            <a href="{{ route('erp.jofotara.hub') }}" class="px-4 py-2 bg-[#343A40] hover:bg-black text-white text-xs font-bold rounded-lg shadow transition">
                {{ t('الفوترة الوطنية (JoFotara)') }}
            </a>
            <button onclick="document.getElementById('newInvoiceModal').classList.remove('hidden')" class="px-4 py-2 bg-[#1F2E4A] text-white text-xs font-bold rounded-lg shadow hover:bg-[#343A40]">
                {{ t('+ تحرير فاتورة جديدة') }}
            </button>
        </div>
    </div>

    <!-- Invoices List Table -->
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden no-print">
        <div class="overflow-x-auto">
            <table class="w-full text-start text-xs">
                <thead class="bg-[#1F2E4A] text-white font-bold">
                    <tr>
                        <th class="py-3.5 px-4">{{ t('رقم الفاتورة') }}</th>
                        <th class="py-3.5 px-4">{{ t('نوع المستند') }}</th>
                        <th class="py-3.5 px-4">{{ t('الطرف الثاني') }}</th>
                        <th class="py-3.5 px-4">{{ t('التاريخ') }}</th>
                        <th class="py-3.5 px-4">{{ t('وسيلة الدفع') }}</th>
                        <th class="py-3.5 px-4">{{ t('الإجمالي شامل الضريبة') }}</th>
                        <th class="py-3.5 px-4">{{ t('الحالة') }}</th>
                        <th class="py-3.5 px-4 text-center">{{ t('الفوترة الوطنية (ISTD)') }}</th>
                        <th class="py-3.5 px-4 text-center">{{ t('طباعة ومعاينة') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 font-medium">
                    @php
                        $payMethodLabels = [
                            'cash' => t('نقداً (كاش)'),
                            'card' => t('بطاقة / فيزا'),
                            'cheque' => t('شيك بنكي'),
                            'bank_transfer' => t('تحويل بنكي'),
                            'credit' => t('آجل على الحساب'),
                        ];
                    @endphp
                    @forelse($invoices as $inv)
                    @php
                        $isReversed = !empty($inv->reversed_at) || ($inv->status ?? '') === 'reversed' || ($inv->document_status ?? '') === 'reversed';
                        $invTypeLabel = match ($inv->type) {
                            'sale' => t('فاتورة بيع'),
                            'purchase' => t('فاتورة شراء'),
                            'return_sale' => t('مردودات مبيعات'),
                            'return_purchase' => t('مردودات مشتريات'),
                            default => t('فاتورة'),
                        };
                    @endphp
                    <tr class="hover:bg-gray-50 transition {{ $isReversed ? 'opacity-75 bg-rose-50/30' : '' }}">
                        <td class="py-3.5 px-4 font-mono font-bold text-[#1F2E4A]"><span class="bidi-ltr">{{ $inv->invoice_no }}</span></td>
                        <td class="py-3.5 px-4">
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $inv->type === 'sale' ? 'bg-emerald-100 text-emerald-800' : 'bg-blue-100 text-blue-800' }}">
                                {{ $invTypeLabel }}
                            </span>
                        </td>
                        <td class="py-3.5 px-4 font-bold text-gray-800">{{ $inv->contact_name }}</td>
                        <td class="py-3.5 px-4 text-slate-600"><span class="font-mono bidi-ltr">{{ $inv->date }}</span></td>
                        <td class="py-3.5 px-4">
                            {{ $payMethodLabels[$inv->payment_method ?? 'credit'] ?? ($inv->payment_method ?? t('آجل على الحساب')) }}
                        </td>
                        <td class="py-3.5 px-4 font-bold text-gray-900"><span class="font-mono bidi-ltr">{{ number_format((float) $inv->grand_total, 3) }} {{ $tenant->currency }}</span></td>
                        <td class="py-3.5 px-4">
                            @if($isReversed)
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800">
                                    {{ t('ملغاة / معكوسة') }}
                                </span>
                            @elseif($inv->status === 'paid')
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A]">
                                    {{ t('مدفوعة') }}
                                </span>
                            @elseif($inv->status === 'partial')
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-sky-100 text-sky-800">
                                    {{ t('مدفوعة جزئياً') }}
                                </span>
                            @else
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">
                                    {{ t('غير مدفوعة') }}
                                </span>
                            @endif
                        </td>
                        <td class="py-3.5 px-4 text-center">
                            @if($isReversed)
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-gray-100 text-gray-500">
                                    {{ t('معكوسة') }}
                                </span>
                            @elseif($inv->type === 'sale')
                                @if(($inv->jofotara_status ?? '') === 'SUBMITTED')
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-700 text-white" title="{{ $inv->jofotara_uuid ?? '' }}">
                                        {{ t('معتمدة رسمياً (ISTD)') }}
                                    </span>
                                @elseif(($inv->jofotara_status ?? '') === 'SIMULATED')
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-sky-100 text-sky-800 border border-sky-300" title="{{ $inv->jofotara_message ?? t('وضع المحاكاة التجريبي') }}">
                                        {{ t('محاكاة تجريبية') }}
                                    </span>
                                @elseif(($inv->jofotara_status ?? '') === 'CONNECTION_FAILED')
                                    <form action="{{ route('erp.invoices.jofotara.submit', $inv->id) }}" method="POST" class="inline">
                                        @csrf
                                        <button type="submit" class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 hover:bg-amber-200 text-amber-800 border border-amber-300 transition" title="{{ $inv->jofotara_message ?? t('تعذر الاتصال بخادم الضريبة، انقر لإعادة المحاولة') }}">
                                            {{ t('إعادة محاولة ↺') }}
                                        </button>
                                    </form>
                                @elseif(($inv->jofotara_status ?? '') === 'REJECTED')
                                    <form action="{{ route('erp.invoices.jofotara.submit', $inv->id) }}" method="POST" class="inline">
                                        @csrf
                                        <button type="submit" class="px-2 py-0.5 rounded text-[10px] font-bold bg-rose-100 hover:bg-rose-200 text-rose-800 border border-rose-300 transition" title="{{ $inv->jofotara_message ?? t('مرفوضة من الضريبة، انقر لإعادة الإرسال') }}">
                                            {{ t('مرفوضة ↺') }}
                                        </button>
                                    </form>
                                @else
                                    <form action="{{ route('erp.invoices.jofotara.submit', $inv->id) }}" method="POST" class="inline">
                                        @csrf
                                        <button type="submit" class="px-2 py-0.5 rounded text-[10px] font-bold bg-[#1F2E4A]/10 hover:bg-[#1F2E4A] text-[#1F2E4A] hover:text-white border border-[#1F2E4A]/30 transition" title="{{ t('إرسال الفاتورة للاعتماد في نظام الفوترة الوطني الأردني') }}">
                                            {{ t('اعتماد JoFotara') }}
                                        </button>
                                    </form>
                                @endif
                            @else
                                <span class="text-gray-400 text-[10px]">-</span>
                            @endif
                        </td>
                        <td class="py-3.5 px-4 text-center">
                            <div class="inline-flex items-center gap-1.5 flex-wrap justify-center">
                                <a
                                    href="{{ route('erp.invoices.print', $inv->id) }}"
                                    class="px-2.5 py-1 bg-[#1F2E4A] text-white hover:bg-[#343A40] rounded-lg text-[11px] font-bold transition"
                                    title="{{ t('طباعة الفاتورة الرسمية (A4) وفق خيارات الطباعة المخصصة') }}"
                                >
                                    A4
                                </a>
                                <button
                                    type="button"
                                    onclick='openThermalPreview(@json($inv))'
                                    class="px-2.5 py-1 bg-[#1F2E4A]/15 text-[#343A40] hover:bg-[#1F2E4A] hover:text-white rounded-lg text-[11px] font-bold transition"
                                    title="{{ t('طباعة إيصال رول حراري 80mm للمحلات والكاشير') }}"
                                >
                                    {{ t('حراري (80mm)') }}
                                </button>
                                <button
                                    type="button"
                                    onclick='openJournalEntryModal("invoice", {{ (int) $inv->id }}, @json($inv->invoice_no))'
                                    class="px-2.5 py-1 bg-emerald-50 text-emerald-800 hover:bg-emerald-700 hover:text-white border border-emerald-200 rounded-lg text-[11px] font-bold transition"
                                    title="{{ t('عرض القيد المحاسبي المرحّل لهذه الفاتورة') }}"
                                >
                                    {{ t('عرض القيد') }}
                                </button>
                                @if(!$isReversed && empty($inv->jofotara_uuid))
                                    <button
                                        type="button"
                                        onclick='openReverseInvoiceModal({{ (int) $inv->id }}, @json($inv->invoice_no))'
                                        class="px-2.5 py-1 bg-rose-50 text-rose-700 hover:bg-rose-700 hover:text-white border border-rose-200 rounded-lg text-[11px] font-bold transition"
                                        title="{{ t('عكس وإلغاء الفاتورة محاسبياً') }}"
                                    >
                                        {{ t('عكس') }}
                                    </button>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="9" class="py-6 text-center text-gray-400">{{ t('لا توجد فواتير مسجلة في النظام') }}</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-4 py-3 border-t border-gray-100 no-print">{{ $invoices->links() }}</div>
    </div>
</div>

<!-- MODAL 1: A4 CORPORATE INVOICE PRINT PREVIEW -->
<div id="modalA4Invoice" class="hidden fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4 overflow-y-auto no-print">
    <div class="bg-white rounded-2xl max-w-4xl w-full p-8 shadow-2xl space-y-5 my-8">
        <div id="printableA4Area" class="relative bg-white p-6 space-y-5 overflow-hidden">
            <div id="a4VoidWatermark" class="hidden pointer-events-none select-none absolute inset-0 flex items-center justify-center z-10">
                <span class="text-6xl font-black tracking-widest text-rose-600/15 border-8 border-rose-600/20 px-8 py-3 rounded-2xl uppercase -rotate-12">VOID / REVERSED</span>
            </div>
            <div id="a4VoidBanner" class="hidden relative z-20 p-3 rounded-xl border-2 border-rose-600 bg-rose-50 text-rose-800 text-center font-black text-sm">
                <div>{{ t('فاتورة ملغاة / معكوسة (VOID / REVERSED)') }}</div>
                <div id="a4VoidReason" class="text-xs font-bold mt-0.5"></div>
            </div>

            <div class="flex justify-between items-start pb-4 border-b-2 border-[#1F2E4A]">
                <div>
                    <h2 class="text-xl font-black text-[#1F2E4A]">{{ $tenant->name }}</h2>
                    <p class="text-xs text-slate-600 font-semibold">{{ $tenant->name_en }}</p>
                    <p class="text-xs text-slate-500 mt-0.5">{{ $tenant->address }} {{ t('- هاتف:') }} <span class="font-mono bidi-ltr">{{ $tenant->phone }}</span></p>
                    <div class="flex gap-4 mt-1.5 text-xs font-bold text-[#1F2E4A]">
                        <span>{{ t('الرقم الضريبي:') }} <span class="font-mono bidi-ltr">{{ $tenant->tax_number }}</span></span>
                        <span>{{ t('السجل التجاري:') }} <span class="font-mono bidi-ltr">{{ $tenant->commercial_record }}</span></span>
                    </div>
                </div>
                <div class="text-end font-mono">
                    <span id="a4DocTitleBadge" class="inline-block px-3 py-1 bg-[#1F2E4A] text-white text-xs font-bold font-sans rounded mb-1">{{ t('فاتورة ضريبية رسمية (A4)') }}</span>
                    <p id="a4InvNo" class="text-base font-black text-gray-800 bidi-ltr"></p>
                    <p id="a4InvDate" class="text-xs text-slate-600 bidi-ltr"></p>
                </div>
            </div>

            <div class="bg-[#F8F9FA] border border-gray-200 p-3.5 rounded-xl flex justify-between items-center text-xs">
                <div>
                    <span class="text-slate-600 block font-semibold">{{ t('صادرة إلى السيد / الشركة:') }}</span>
                    <h4 id="a4ContactName" class="text-sm font-bold text-[#1F2E4A] mt-0.5"></h4>
                </div>
                <div class="text-end">
                    <span class="text-slate-600 block font-semibold">{{ t('طريقة السداد المعتمدة:') }}</span>
                    <p id="a4PayMethod" class="font-bold text-gray-800 text-sm"></p>
                </div>
            </div>

            <table class="w-full text-start text-xs">
                <thead class="bg-[#1F2E4A] text-white font-bold">
                    <tr>
                        <th class="py-2.5 px-3">#</th>
                        <th class="py-2.5 px-3">{{ t('البيان / الصنف') }}</th>
                        <th class="py-2.5 px-3 text-center">{{ t('الوحدة') }}</th>
                        <th class="py-2.5 px-3 text-center">{{ t('الكمية') }}</th>
                        <th class="py-2.5 px-3 text-center">{{ t('سعر الوحدة') }}</th>
                        <th class="py-2.5 px-3 text-end">{{ t('المجموع الصافي') }}</th>
                    </tr>
                </thead>
                <tbody id="a4ItemsBody" class="divide-y divide-gray-100 font-medium">
                </tbody>
            </table>

            <div class="flex justify-between items-start pt-4 border-t border-gray-200 text-xs print-totals print-avoid-break">
                <div class="space-y-2 max-w-sm">
                    <div class="text-[11px] text-slate-600 leading-relaxed">
                        <span class="font-bold text-gray-700 block mb-0.5">{{ t('الشروط وسياسة الضمان:') }}</span>
                        {{ $tenant->invoice_notes }}
                    </div>
                </div>

                <div class="w-60 bg-gray-50 p-3 rounded-xl border text-start space-y-1.5">
                    <div class="flex justify-between text-slate-600">
                        <span>{{ t('المجموع الصافي:') }}</span>
                        <span id="a4Subtotal" class="font-mono font-bold bidi-ltr"></span>
                    </div>
                    <div class="flex justify-between text-slate-600">
                        <span id="a4TaxLabel">{{ t('ضريبة المبيعات:') }}</span>
                        <span id="a4Tax" class="font-mono font-bold bidi-ltr"></span>
                    </div>
                    <div class="flex justify-between text-base font-black text-[#1F2E4A] pt-2 border-t">
                        <span>{{ t('الصافي المطلوب:') }}</span>
                        <span id="a4Grand" class="font-mono bidi-ltr"></span>
                    </div>
                </div>
            </div>
        </div>

        <div class="flex justify-end gap-2 pt-4 border-t no-print">
            <a id="a4OfficialPrintLink" href="{{ route('erp.invoices') }}" class="px-4 py-2 text-xs font-bold text-[#1F2E4A] bg-gray-100 rounded-lg">{{ t('صفحة الطباعة الرسمية') }}</a>
            <button onclick="document.getElementById('modalA4Invoice').classList.add('hidden')" class="px-4 py-2 text-xs font-bold text-slate-600 bg-gray-100 rounded-lg">{{ t('إغلاق') }}</button>
            <button onclick="printA4()" class="px-6 py-2 text-xs font-bold text-white bg-[#1F2E4A] rounded-lg shadow">
                {{ t('طباعة فورية على طابعة A4') }}
            </button>
        </div>
    </div>
</div>

<!-- MODAL 2: THERMAL RECEIPT 80MM PRINT PREVIEW (QA-012 VOID + QA-117 Dynamic Title) -->
<div id="modalThermalInvoice" class="hidden fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4 overflow-y-auto no-print">
    <div class="bg-white rounded-2xl max-w-sm w-full p-6 shadow-2xl space-y-4 my-8">
        <div class="flex justify-between items-center pb-2 border-b no-print">
            <h3 class="text-xs font-bold text-[#1F2E4A]">{{ t('معاينة إيصال الرول الحراري (Thermal 80mm)') }}</h3>
            <button onclick="document.getElementById('modalThermalInvoice').classList.add('hidden')" class="text-slate-500 hover:text-slate-800 font-bold text-lg leading-none">&times;</button>
        </div>

        <div id="printableThermalArea" class="relative bg-white p-2.5 text-xs font-sans space-y-2 border border-dashed border-gray-400 rounded overflow-hidden" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
            <!-- QA-012: Prominent VOID / REVERSED Watermark & Banner inside Thermal Modal -->
            <div id="thVoidWatermark" class="hidden pointer-events-none select-none absolute inset-0 flex items-center justify-center z-10">
                <span class="text-3xl font-black tracking-widest text-rose-600/20 border-4 border-rose-600/25 px-3 py-1 rounded uppercase -rotate-12">VOID</span>
            </div>
            <div id="thVoidBanner" class="hidden relative z-20 p-2 rounded border-2 border-rose-600 bg-rose-50 text-rose-800 text-center font-black text-[11px]">
                <div>{{ t('فاتورة ملغاة / معكوسة (VOID / REVERSED)') }}</div>
                <div id="thVoidReason" class="text-[9.5px] font-bold mt-0.5"></div>
            </div>

            <div class="text-center pb-2 border-b border-dashed border-gray-400">
                <h4 class="font-black text-sm text-gray-900">{{ (app()->getLocale() === 'en' && !empty($tenant->name_en)) ? $tenant->name_en : $tenant->name }}</h4>
                @if(!empty($tenant->address))
                    <p class="text-[10px] text-slate-600">{{ $tenant->address }}</p>
                @endif
                @if(!empty($tenant->tax_number))
                    <p class="text-[10px] text-slate-700 font-bold">{{ t('رقم ضريبي:') }} <span class="font-mono bidi-ltr">{{ $tenant->tax_number }}</span></p>
                @endif
                <span id="thDocTitleBadge" class="inline-block px-2 py-0.5 bg-gray-100 text-[10px] font-black rounded mt-1">{{ t('فاتورة مبيعات') }}</span>
            </div>

            <div class="text-[10px] space-y-0.5 text-gray-800 pb-1.5 border-b border-dashed border-gray-400">
                <div class="flex justify-between gap-2"><span>{{ t('رقم الفاتورة:') }}</span><span id="thInvNo" class="font-mono font-bold bidi-ltr"></span></div>
                <div class="flex justify-between gap-2"><span>{{ t('التاريخ:') }}</span><span id="thDate" class="font-mono bidi-ltr"></span></div>
                <div class="flex justify-between gap-2"><span>{{ t('الطرف الثاني:') }}</span><span id="thContact" class="font-bold text-end"></span></div>
                <div class="flex justify-between gap-2"><span>{{ t('وسيلة السداد:') }}</span><span id="thPayMethod" class="font-bold"></span></div>
            </div>

            <table class="w-full text-start text-[10px] py-1 border-b border-dashed border-gray-400">
                <thead>
                    <tr class="border-b border-gray-400 font-black">
                        <th class="py-1 text-start">{{ t('الصنف') }}</th>
                        <th class="py-1 text-center num-cell">{{ t('الكمية') }}</th>
                        <th class="py-1 text-end num-cell">{{ t('المبلغ') }}</th>
                    </tr>
                </thead>
                <tbody id="thItemsBody">
                </tbody>
            </table>

            <div class="space-y-1 text-[10.5px] pt-1 print-totals print-avoid-break">
                <div class="flex justify-between gap-2"><span>{{ t('الصافي:') }}</span><span id="thSubtotal" class="font-mono num-cell bidi-ltr"></span></div>
                <div class="flex justify-between gap-2"><span id="thTaxLabel">{{ t('الضريبة:') }}</span><span id="thTax" class="font-mono num-cell bidi-ltr"></span></div>
                <div class="flex justify-between gap-2 text-xs font-black pt-1 border-t border-gray-800">
                    <span>{{ t('الإجمالي المستحق:') }}</span>
                    <span id="thGrand" class="font-mono num-cell bidi-ltr"></span>
                </div>
            </div>

            <div class="text-center text-[9.5px] text-slate-600 pt-2 border-t border-dashed border-gray-400">
                {{ t('شكراً لزيارتكم - البضاعة المباعة تخضع للشروط المعتمدة') }}
            </div>
        </div>

        <div class="flex justify-end gap-2 pt-2 no-print">
            <a id="thOfficialPrintLink" href="{{ route('erp.invoices') }}" class="px-3 py-1.5 text-xs font-bold text-[#1F2E4A] bg-gray-100 rounded-lg">{{ t('طباعة رسمية') }}</a>
            <button onclick="document.getElementById('modalThermalInvoice').classList.add('hidden')" class="px-3 py-1.5 text-xs font-bold text-slate-600 bg-gray-100 rounded-lg">{{ t('إلغاء') }}</button>
            <button onclick="printThermal()" class="px-5 py-1.5 text-xs font-bold text-white bg-[#1F2E4A] rounded-lg shadow">
                {{ t('طباعة على الطابعة الحرارية') }}
            </button>
        </div>
    </div>
</div>

<!-- MODAL: REVERSE INVOICE CONFIRMATION -->
<div id="reverseInvoiceModal" class="hidden fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4 overflow-y-auto no-print">
    <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4">
        <div class="flex justify-between items-center pb-3 border-b">
            <h3 class="text-base font-bold text-rose-700">{{ t('عكس وإلغاء الفاتورة') }} <span id="revInvoiceNo" class="font-mono"></span></h3>
            <button type="button" onclick="document.getElementById('reverseInvoiceModal').classList.add('hidden')" class="text-gray-400 text-xl font-bold">&times;</button>
        </div>
        <form id="reverseInvoiceForm" method="POST" action="" class="space-y-3 text-xs">
            @csrf
            <p class="text-gray-600">{{ t('سيتم إنشاء قيد محاسبي عكسي وإعادة كميات المخزون وإلغاء الفاتورة.') }}</p>
            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('سبب العكس (إلزامي، 5 أحرف على الأقل):') }}</label>
                <input type="text" name="reason" id="revReasonInput" required minlength="5" maxlength="500" placeholder="{{ t('سبب عكس الفاتورة...') }}" class="w-full p-2.5 border rounded-lg bg-gray-50">
            </div>
            <div class="flex justify-end gap-2 pt-2 border-t">
                <button type="button" onclick="document.getElementById('reverseInvoiceModal').classList.add('hidden')" class="px-4 py-2 font-bold text-gray-500 bg-gray-100 rounded-lg">{{ t('إلغاء') }}</button>
                <button type="submit" class="px-5 py-2 font-bold text-white bg-rose-700 hover:bg-rose-800 rounded-lg shadow">{{ t('تأكيد عكس الفاتورة') }}</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL 3: NEW INVOICE CREATION -->
<div id="newInvoiceModal" class="hidden fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4 overflow-y-auto no-print">
    <div class="bg-white rounded-2xl max-w-4xl w-full p-6 shadow-2xl space-y-4 my-8">
        <div class="flex justify-between items-center pb-3 border-b">
            <h3 class="text-base font-bold text-[#1F2E4A]">{{ t('تحرير فاتورة تجارية رسمية') }}</h3>
            <button onclick="document.getElementById('newInvoiceModal').classList.add('hidden')" class="text-gray-400 text-xl font-bold">&times;</button>
        </div>

        <form action="{{ route('erp.invoices.store') }}" method="POST" id="mainInvoiceForm" class="space-y-4">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                <div>
                    <label class="block font-semibold mb-1">{{ t('الطرف الثاني (العميل / المورد)') }}</label>
                    <select name="contact_id" class="w-full p-2 border rounded-lg bg-gray-50" required>
                        @foreach($contacts as $c)
                        <option value="{{ $c->id }}">{{ $c->name }} ({{ $c->type }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-semibold mb-1">{{ t('نوع المستند') }}</label>
                    <select name="type" class="w-full p-2 border rounded-lg bg-gray-50">
                        <option value="sale">{{ t('فاتورة مبيعات (ضريبية)') }}</option>
                        <option value="purchase">{{ t('فاتورة مشتريات (توريد)') }}</option>
                    </select>
                </div>
                <div>
                    <label class="block font-semibold mb-1">{{ t('طريقة السداد') }}</label>
                    <select name="payment_method" class="w-full p-2 border rounded-lg bg-gray-50">
                        <option value="cash">{{ t('نقداً (الصندوق الرئيسي)') }}</option>
                        <option value="credit">{{ t('آجل على الحساب') }}</option>
                        <option value="card">{{ t('بطاقة بنكية إلكترونية') }}</option>
                        <option value="cheque">{{ t('شيك بنكي') }}</option>
                    </select>
                </div>
            </div>

            <div class="border rounded-xl p-3 bg-gray-50/50 space-y-3">
                <div class="flex justify-between items-center">
                    <h4 class="text-xs font-bold text-[#1F2E4A]">{{ t('بنود وأصناف الفاتورة') }}</h4>
                    <button type="button" onclick="addInvoiceRow()" class="text-xs text-[#1F2E4A] font-bold hover:underline">
                        {{ t('+ إضافة سطر صنف جديد') }}
                    </button>
                </div>

                <div id="invoiceRowsContainer" class="space-y-2"></div>

                <div class="flex justify-end pt-2 text-xs">
                    <div class="w-64 bg-white p-3 rounded-lg border space-y-1">
                        <div class="flex justify-between text-gray-600">
                            <span>{{ t('المجموع الصافي:') }}</span>
                            <span id="invFormSubtotalDisplay" class="font-bold">0.000 {{ $tenant->currency }}</span>
                        </div>
                        <div class="flex justify-between text-gray-600">
                            <span>{{ t('ضريبة المبيعات (') }}{{ rtrim(rtrim(number_format((float) ($tenant->tax_rate ?? 16), 2, '.', ''), '0'), '.') }}%):</span>
                            <span id="invFormTaxDisplay" class="font-bold">0.000 {{ $tenant->currency }}</span>
                        </div>
                        <div class="flex justify-between text-sm font-black text-[#1F2E4A] pt-2 border-t">
                            <span>{{ t('المجموع النهائي:') }}</span>
                            <span id="invFormGrandDisplay">0.000 {{ $tenant->currency }}</span>
                        </div>
                    </div>
                </div>
            </div>

            <input type="hidden" name="subtotal" id="invHiddenSubtotal" value="0">
            <input type="hidden" name="tax_total" id="invHiddenTax" value="0">
            <input type="hidden" name="grand_total" id="invHiddenGrand" value="0">

            <div>
                <label class="block text-xs font-semibold mb-1">{{ t('ملاحظات وشروط الفاتورة') }}</label>
                <textarea name="notes" rows="2" class="w-full text-xs p-2 border rounded-lg bg-gray-50" placeholder="{{ t('ملاحظات إضافية...') }}"></textarea>
            </div>

            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('newInvoiceModal').classList.add('hidden')" class="px-4 py-2 text-xs font-bold text-gray-500 bg-gray-100 rounded-lg">{{ t('إلغاء') }}</button>
                <button type="submit" class="px-6 py-2 text-xs font-bold text-white bg-[#1F2E4A] rounded-lg shadow">{{ t('حفظ وترحيل الفاتورة') }}</button>
            </div>
        </form>
    </div>
</div>

<script>
    const availableProducts = @json($products);
    const taxRate = {{ $tenant->tax_rate ?? 16 }};
    const currency = '{{ $tenant->currency ?? "JOD" }}';
    const paymentLabelsMap = {
        cash: @json(t('نقداً (كاش)')),
        card: @json(t('بطاقة / فيزا')),
        cheque: @json(t('شيك بنكي')),
        bank_transfer: @json(t('تحويل بنكي')),
        credit: @json(t('آجل على الحساب')),
    };
    const defaultUnitLabel = @json(t('قطعة'));
    let rowIndex = 0;

    function escHtml(v) {
        return String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function openReverseInvoiceModal(invId, invNo) {
        document.getElementById('revInvoiceNo').innerText = invNo || '';
        document.getElementById('revReasonInput').value = '';
        document.getElementById('reverseInvoiceForm').action = '/invoices/' + encodeURIComponent(invId) + '/reverse';
        document.getElementById('reverseInvoiceModal').classList.remove('hidden');
    }

    const invoiceTypeTitles = {
        sale: @json(t('فاتورة مبيعات')),
        purchase: @json(t('فاتورة مشتريات')),
        return_sale: @json(t('مردودات مبيعات')),
        sale_return: @json(t('مردودات مبيعات')),
        return_purchase: @json(t('مردودات مشتريات')),
        purchase_return: @json(t('مردودات مشتريات')),
    };

    function invoiceEffectiveTaxLabel(inv, prefixLabel) {
        const sub = parseFloat(inv.subtotal || 0);
        const tx = parseFloat(inv.tax_total || 0);
        let pct = taxRate;
        if (sub > 0.0005) {
            pct = tx > 0.0005 ? Math.round((tx / sub) * 10000) / 100 : 0;
        }
        return prefixLabel + ' (' + pct + '%):';
    }

    function openA4Preview(inv) {
        const isRev = Boolean(inv.reversed_at || inv.status === 'reversed' || inv.document_status === 'reversed');
        document.getElementById('a4VoidWatermark')?.classList.toggle('hidden', !isRev);
        document.getElementById('a4VoidBanner')?.classList.toggle('hidden', !isRev);
        const a4ReasonEl = document.getElementById('a4VoidReason');
        if (a4ReasonEl) a4ReasonEl.textContent = inv.reversal_reason ? (@json(t('السبب: ')) + inv.reversal_reason) : '';

        const a4TitleEl = document.getElementById('a4DocTitleBadge');
        if (a4TitleEl) a4TitleEl.textContent = invoiceTypeTitles[inv.type] || @json(t('فاتورة ضريبية رسمية (A4)'));

        document.getElementById('a4InvNo').innerText = inv.invoice_no;
        document.getElementById('a4InvDate').innerText = @json(t('التاريخ: ')) + inv.date;
        document.getElementById('a4ContactName').innerText = inv.contact_name;
        document.getElementById('a4PayMethod').innerText = paymentLabelsMap[inv.payment_method] || paymentLabelsMap.credit;
        document.getElementById('a4Subtotal').innerText = parseFloat(inv.subtotal).toFixed(3) + ' ' + currency;
        document.getElementById('a4TaxLabel').innerText = invoiceEffectiveTaxLabel(inv, @json(t('ضريبة المبيعات')));
        document.getElementById('a4Tax').innerText = parseFloat(inv.tax_total).toFixed(3) + ' ' + currency;
        document.getElementById('a4Grand').innerText = parseFloat(inv.grand_total).toFixed(3) + ' ' + currency;

        const a4Link = document.getElementById('a4OfficialPrintLink');
        if (a4Link) a4Link.href = '/invoices/' + encodeURIComponent(inv.id) + '/print';

        const items = Array.isArray(inv.items) && inv.items.length ? inv.items : [{
            item_name: inv.notes || (invoiceTypeTitles[inv.type] || @json(t('فاتورة'))),
            unit: defaultUnitLabel,
            quantity: 1,
            unit_price: parseFloat(inv.subtotal || 0),
            total: parseFloat(inv.subtotal || 0),
        }];
        document.getElementById('a4ItemsBody').innerHTML = items.map((it, idx) => `
            <tr>
                <td class="py-2.5 px-3">${idx + 1}</td>
                <td class="py-2.5 px-3 font-bold text-gray-800">${escHtml(it.item_name)}</td>
                <td class="py-2.5 px-3 text-center">${escHtml(it.unit || defaultUnitLabel)}</td>
                <td class="py-2.5 px-3 text-center font-bold">${Number(it.quantity || 1)}</td>
                <td class="py-2.5 px-3 text-center font-mono"><span class="bidi-ltr">${parseFloat(it.unit_price || 0).toFixed(3)}</span></td>
                <td class="py-2.5 px-3 text-end font-mono font-bold"><span class="bidi-ltr">${parseFloat(it.total || 0).toFixed(3)}</span></td>
            </tr>
        `).join('');

        document.getElementById('modalA4Invoice').classList.remove('hidden');
    }

    function openThermalPreview(inv) {
        const isRev = Boolean(inv.reversed_at || inv.status === 'reversed' || inv.document_status === 'reversed');
        document.getElementById('thVoidWatermark')?.classList.toggle('hidden', !isRev);
        document.getElementById('thVoidBanner')?.classList.toggle('hidden', !isRev);
        const thReasonEl = document.getElementById('thVoidReason');
        if (thReasonEl) thReasonEl.textContent = inv.reversal_reason ? (@json(t('السبب: ')) + inv.reversal_reason) : '';

        const thTitleEl = document.getElementById('thDocTitleBadge');
        if (thTitleEl) thTitleEl.textContent = invoiceTypeTitles[inv.type] || @json(t('فاتورة مبيعات'));

        document.getElementById('thInvNo').innerText = inv.invoice_no;
        document.getElementById('thDate').innerText = inv.date;
        document.getElementById('thContact').innerText = inv.contact_name;
        document.getElementById('thPayMethod').innerText = paymentLabelsMap[inv.payment_method] || inv.payment_method;
        document.getElementById('thSubtotal').innerText = parseFloat(inv.subtotal).toFixed(3) + ' ' + currency;
        document.getElementById('thTaxLabel').innerText = invoiceEffectiveTaxLabel(inv, @json(t('الضريبة')));
        document.getElementById('thTax').innerText = parseFloat(inv.tax_total).toFixed(3) + ' ' + currency;
        document.getElementById('thGrand').innerText = parseFloat(inv.grand_total).toFixed(3) + ' ' + currency;

        const thLink = document.getElementById('thOfficialPrintLink');
        if (thLink) thLink.href = '/invoices/' + encodeURIComponent(inv.id) + '/print?format=thermal';

        const items = Array.isArray(inv.items) && inv.items.length ? inv.items : [{
            item_name: inv.notes || (invoiceTypeTitles[inv.type] || @json(t('فاتورة'))),
            quantity: 1,
            total: parseFloat(inv.grand_total || inv.subtotal || 0),
        }];
        document.getElementById('thItemsBody').innerHTML = items.map(it => `
            <tr>
                <td class="py-1 font-bold">${escHtml(it.item_name)}</td>
                <td class="py-1 text-center font-mono num-cell">${Number(it.quantity || 1)}</td>
                <td class="py-1 text-end font-mono font-bold num-cell"><span class="bidi-ltr">${parseFloat(it.total || 0).toFixed(3)}</span></td>
            </tr>
        `).join('');

        document.getElementById('modalThermalInvoice').classList.remove('hidden');
    }

    function printA4() {
        watheeqPrint('printableA4Area', 'a4');
    }

    function printThermal() {
        watheeqPrint('printableThermalArea', 'thermal');
    }

    function addInvoiceRow() {
        const container = document.getElementById('invoiceRowsContainer');
        const div = document.createElement('div');
        div.className = 'grid grid-cols-12 gap-2 items-center bg-white p-2 rounded-lg border text-xs';
        div.id = `invRow_${rowIndex}`;

        let options = '';
        availableProducts.forEach(p => {
            const safePrice = Number(p.sale_price || 0);
            options += `<option value="${Number(p.id) || 0}" data-price="${safePrice}" data-unit="${escHtml(p.unit || '')}">${escHtml(p.name)} (${safePrice.toFixed(3)} ${escHtml(currency)})</option>`;
        });

        div.innerHTML = `
            <div class="col-span-5">
                <select name="items[${rowIndex}][product_id]" onchange="updateRowPrice(${rowIndex}, this)" class="w-full p-1.5 border rounded">
                    ${options}
                </select>
                <input type="hidden" name="items[${rowIndex}][name]" id="rowName_${rowIndex}" value="${escHtml(availableProducts[0]?.name || '')}">
                <input type="hidden" name="items[${rowIndex}][unit]" id="rowUnit_${rowIndex}" value="${escHtml(availableProducts[0]?.unit || defaultUnitLabel)}">
            </div>
            <div class="col-span-2">
                <input type="number" min="1" value="1" name="items[${rowIndex}][qty]" id="rowQty_${rowIndex}" oninput="calcInvoiceTotals()" class="w-full p-1.5 border rounded text-center font-mono">
            </div>
            <div class="col-span-2">
                <input type="number" step="0.001" value="${availableProducts[0]?.sale_price || 0}" name="items[${rowIndex}][price]" id="rowPrice_${rowIndex}" oninput="calcInvoiceTotals()" class="w-full p-1.5 border rounded text-center font-mono">
            </div>
            <div class="col-span-2 text-center font-bold font-mono text-[#1F2E4A]" id="rowTotal_${rowIndex}">
                ${availableProducts[0]?.sale_price || 0}
            </div>
            <div class="col-span-1 text-center">
                <button type="button" onclick="removeInvoiceRow(${rowIndex})" class="text-red-500 font-bold hover:text-red-700">&times;</button>
            </div>
        `;

        container.appendChild(div);
        rowIndex++;
        calcInvoiceTotals();
    }

    function removeInvoiceRow(idx) {
        const row = document.getElementById(`invRow_${idx}`);
        if (row) {
            row.remove();
            calcInvoiceTotals();
        }
    }

    function updateRowPrice(idx, select) {
        const option = select.options[select.selectedIndex];
        const price = option.dataset.price;
        const unit = option.dataset.unit;
        document.getElementById(`rowPrice_${idx}`).value = price;
        document.getElementById(`rowName_${idx}`).value = option.text;
        document.getElementById(`rowUnit_${idx}`).value = unit;
        calcInvoiceTotals();
    }

    function calcInvoiceTotals() {
        let subtotal = 0;
        for (let i = 0; i < rowIndex; i++) {
            const row = document.getElementById(`invRow_${i}`);
            if (row) {
                const qty = parseFloat(document.getElementById(`rowQty_${i}`).value) || 0;
                const price = parseFloat(document.getElementById(`rowPrice_${i}`).value) || 0;
                const lineTot = qty * price;
                document.getElementById(`rowTotal_${i}`).innerText = lineTot.toFixed(3);
                subtotal += lineTot;
            }
        }

        const tax = (subtotal * taxRate) / 100;
        const grand = subtotal + tax;

        document.getElementById('invFormSubtotalDisplay').innerText = subtotal.toFixed(3) + ' ' + currency;
        document.getElementById('invFormTaxDisplay').innerText = tax.toFixed(3) + ' ' + currency;
        document.getElementById('invFormGrandDisplay').innerText = grand.toFixed(3) + ' ' + currency;

        document.getElementById('invHiddenSubtotal').value = subtotal.toFixed(3);
        document.getElementById('invHiddenTax').value = tax.toFixed(3);
        document.getElementById('invHiddenGrand').value = grand.toFixed(3);
    }

    document.addEventListener('DOMContentLoaded', () => {
        addInvoiceRow();
    });
</script>
@endsection

