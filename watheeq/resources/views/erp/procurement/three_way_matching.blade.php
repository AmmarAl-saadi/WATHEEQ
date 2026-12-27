@extends('layouts.app')

@section('title', t('نظام المطابقة الثلاثية للمشتريات (Three-Way Matching)'))

@section('content')
@php
    $currency = $tenant->currency ?? 'JOD';
    $isEn = app()->getLocale() === 'en';
@endphp
<div class="space-y-5 min-w-0 max-w-full" dir="{{ $isEn ? 'ltr' : 'rtl' }}">
    <!-- Header & Action Controls -->
    <div class="bg-white p-4 sm:p-5 rounded-2xl border border-gray-200 shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-4 no-print">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2 mb-1">
                <span class="px-2.5 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A] border border-[#1F2E4A]/20">{{ t('المشتريات — سلسلة التوريد') }}</span>
                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-emerald-50 text-emerald-800 border border-emerald-200">{{ t('التدقيق الآلي مفعل') }}</span>
            </div>
            <h1 class="text-lg sm:text-xl font-black text-[#1F2E4A]">{{ t('نظام المطابقة الثلاثية للمشتريات (Three-Way Matching)') }}</h1>
            <p class="text-xs text-gray-500 mt-0.5 flex flex-wrap items-center gap-1.5">
                <span>{{ t('التدقيق الرقابي بين:') }}</span>
                <span class="font-bold text-[#1F2E4A]">{{ t('أمر الشراء (PO)') }}</span>
                <i class="bi {{ $isEn ? 'bi-arrow-right' : 'bi-arrow-left' }} text-gray-400"></i>
                <span class="font-bold text-[#1F2E4A]">{{ t('سند الاستلام (GRN)') }}</span>
                <i class="bi {{ $isEn ? 'bi-arrow-right' : 'bi-arrow-left' }} text-gray-400"></i>
                <span class="font-bold text-[#1F2E4A]">{{ t('فاتورة المورد (Supplier Invoice)') }}</span>
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2 w-full md:w-auto">
            <a href="{{ route('erp.procurement.chain') }}" class="px-3 py-2 bg-gray-100 hover:bg-gray-200 text-[#1F2E4A] rounded-xl text-xs font-bold transition whitespace-nowrap">
                {{ t('المشتريات — سلسلة التوريد') }}
            </a>
            <button type="button" onclick="document.getElementById('newPoModal').classList.remove('hidden')" class="px-3.5 py-2 border border-[#1F2E4A] text-[#1F2E4A] hover:bg-[#1F2E4A] hover:text-white rounded-xl text-xs font-bold transition whitespace-nowrap">
                + {{ t('أمر شراء جديد (PO)') }}
            </button>
            <button type="button" onclick="document.getElementById('newGrnModal').classList.remove('hidden')" class="px-4 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-xl text-xs font-bold shadow-sm transition whitespace-nowrap">
                + {{ t('سند استلام بضاعة (GRN)') }}
            </button>
        </div>
    </div>

    <!-- Summary KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white p-4 rounded-2xl border border-gray-200 shadow-sm">
            <span class="text-xs font-semibold text-gray-500 block">{{ t('سندات الاستلام') }}</span>
            <div class="text-2xl font-black text-[#1F2E4A] font-mono mt-1">{{ $summary['total'] ?? 0 }}</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-emerald-200 shadow-sm">
            <span class="text-xs font-semibold text-emerald-700 block">{{ t('مطابق 100% (معتمد للصرف)') }}</span>
            <div class="text-2xl font-black text-emerald-700 font-mono mt-1">{{ $summary['matched'] ?? 0 }}</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-rose-200 shadow-sm">
            <span class="text-xs font-semibold text-rose-700 block">{{ t('فروقات في السعر/الكمية') }}</span>
            <div class="text-2xl font-black text-rose-700 font-mono mt-1">{{ $summary['variance'] ?? 0 }}</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-amber-200 shadow-sm">
            <span class="text-xs font-semibold text-amber-700 block">{{ t('بانتظار وصول فاتورة المورد') }}</span>
            <div class="text-2xl font-black text-amber-700 font-mono mt-1">{{ $summary['awaiting_invoice'] ?? 0 }}</div>
        </div>
    </div>

    <!-- Audit Rules Summary Card (Aligned honestly with automated variance monitoring — QA-050) -->
    <div class="bg-slate-50 rounded-2xl border border-slate-200 p-4 shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-3">
        <div class="min-w-0">
            <div class="text-xs font-black text-[#1F2E4A]">{{ t('لوحة التدقيق الرقابي والمطابقة الثلاثية:') }}</div>
            <p class="text-[11px] text-gray-600 mt-1 leading-relaxed">
                {{ t('يقوم النظام تلقائياً بمقارنة قيم وكميات أمر الشراء (PO) مع سند الاستلام الفعلي (GRN) وفاتورة المورد، وإبراز أي فروقات سعرية أو كمية فوراً قبل اعتماد الصرف مع تقرير مطابقة قابل للطباعة والتوثيق.') }}
            </p>
        </div>
        <span class="px-3 py-1.5 rounded-xl bg-emerald-100 text-emerald-800 text-[11px] font-bold shrink-0">
            {{ t('مراقبة آلية للفروقات وتكرار الفواتير') }}
        </span>
    </div>

    <!-- Goods Receipt Notes & Three-Way Matching Table -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b border-gray-200 bg-gray-50 flex flex-wrap justify-between items-center gap-2">
            <h2 class="text-xs sm:text-sm font-black text-[#1F2E4A]">{{ t('سجل سندات الاستلام وتدقيق المطابقة مع أوامر الشراء والفواتير') }}</h2>
            <span class="px-2.5 py-0.5 rounded-lg bg-[#1F2E4A] text-white text-[10px] font-bold">{{ t('التدقيق الآلي مفعل') }}</span>
        </div>
        <div class="overflow-x-auto w-full max-w-full">
            <table class="w-full text-start text-xs">
                <thead class="bg-[#1F2E4A] text-white font-bold text-[11px]">
                    <tr>
                        <th class="py-3 px-3 whitespace-nowrap">{{ t('رقم سند الاستلام (GRN)') }}</th>
                        <th class="py-3 px-3 whitespace-nowrap">{{ t('أمر الشراء المرتبط (PO)') }}</th>
                        <th class="py-3 px-3 whitespace-nowrap">{{ t('فاتورة المورد') }}</th>
                        <th class="py-3 px-3 whitespace-nowrap">{{ t('المورد') }}</th>
                        <th class="py-3 px-3 whitespace-nowrap">{{ t('تاريخ الاستلام') }}</th>
                        <th class="py-3 px-3 whitespace-nowrap">{{ t('رقم إرسالية المورد') }}</th>
                        <th class="py-3 px-3 whitespace-nowrap">{{ t('المستودع المستقبل') }}</th>
                        <th class="py-3 px-3 text-center whitespace-nowrap">{{ t('القيمة الإجمالية (د.أ)') }}</th>
                        <th class="py-3 px-3 text-center whitespace-nowrap">{{ t('الفارق') }}</th>
                        <th class="py-3 px-3 text-center whitespace-nowrap">{{ t('حالة المطابقة الثلاثية') }}</th>
                        <th class="py-3 px-3 text-center whitespace-nowrap no-print">{{ t('إجراءات التدقيق') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 font-medium">
                    @forelse($grnRecords as $g)
                        @php
                            $netVar = $g->grn_inv_variance ?? $g->po_grn_variance ?? 0.0;
                            $hasPoGrnVar = $g->po_grn_variance !== null && abs($g->po_grn_variance) >= 0.001;
                            $hasGrnInvVar = $g->grn_inv_variance !== null && abs($g->grn_inv_variance) >= 0.001;
                        @endphp
                        <tr class="hover:bg-gray-50 transition">
                            <td class="py-3 px-3 font-mono font-bold text-[#1F2E4A] whitespace-nowrap">{{ $g->grn_no }}</td>
                            <td class="py-3 px-3 font-mono whitespace-nowrap">
                                @if($g->po_no)
                                    <span class="font-bold text-gray-800 block">{{ $g->po_no }}</span>
                                    <span class="text-[10px] text-gray-500">{{ number_format((float) $g->po_total, 3) }} {{ $currency }}</span>
                                @else
                                    <span class="text-gray-400">{{ t('بدون أمر شراء') }}</span>
                                @endif
                            </td>
                            <td class="py-3 px-3 font-mono whitespace-nowrap">
                                @if($g->invoice_no)
                                    <span class="font-bold text-gray-800 block">{{ $g->invoice_no }}</span>
                                    <span class="text-[10px] text-gray-500">{{ number_format((float) $g->invoice_total, 3) }} {{ $currency }}</span>
                                @else
                                    <span class="text-amber-700 text-[10px] font-sans font-bold">{{ t('بانتظار وصول فاتورة المورد') }}</span>
                                @endif
                            </td>
                            <td class="py-3 px-3">{{ $g->supplier_name ?? '—' }}</td>
                            <td class="py-3 px-3 font-mono whitespace-nowrap">{{ $g->receipt_date }}</td>
                            <td class="py-3 px-3 font-mono">{{ $g->delivery_note_no ?? '—' }}</td>
                            <td class="py-3 px-3">{{ $g->warehouse_name ?? t('المستودع الرئيسي') }}</td>
                            <td class="py-3 px-3 text-center font-mono font-bold whitespace-nowrap">{{ number_format((float) $g->total_received_value, 3) }}</td>
                            <td class="py-3 px-3 text-center font-mono font-bold whitespace-nowrap {{ ($hasPoGrnVar || $hasGrnInvVar) ? 'text-rose-700' : 'text-emerald-700' }}">
                                @if($hasGrnInvVar)
                                    {{ number_format((float) $g->grn_inv_variance, 3) }}
                                @elseif($hasPoGrnVar)
                                    {{ number_format((float) $g->po_grn_variance, 3) }}
                                @else
                                    0.000
                                @endif
                            </td>
                            <td class="py-3 px-3 text-center whitespace-nowrap">
                                @if($g->computed_status === 'matched' || $g->computed_status === 'approved_with_exception')
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">{{ t('مطابق 100% (معتمد للصرف)') }}</span>
                                @elseif($g->computed_status === 'variance_detected')
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800">{{ t('فروقات في السعر/الكمية') }}</span>
                                @else
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">{{ t('بانتظار وصول فاتورة المورد') }}</span>
                                @endif
                            </td>
                            <td class="py-3 px-3 text-center whitespace-nowrap no-print">
                                <button
                                    type="button"
                                    data-report='@json($g->matching_report)'
                                    onclick="openMatchingReportModal(this)"
                                    class="px-3 py-1 bg-slate-100 hover:bg-[#1F2E4A] text-[#1F2E4A] hover:text-white rounded-lg text-[11px] font-bold border border-slate-200 transition"
                                >
                                    {{ t('تقرير المطابقة') }}
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="11" class="text-center py-8 text-gray-400">
                                {{ t('لا يوجد سندات استلام مسجلة حالياً. استخدم الأزرار العلوية لإنشاء أمر شراء أو سند استلام.') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal: New PO -->
<div id="newPoModal" class="hidden fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4 overflow-y-auto no-print">
    <div class="bg-white rounded-2xl max-w-md w-full p-5 shadow-2xl space-y-4 my-8" dir="{{ $isEn ? 'ltr' : 'rtl' }}">
        <div class="flex justify-between items-center pb-3 border-b">
            <h3 class="text-sm font-black text-[#1F2E4A]">{{ t('إنشاء أمر شراء معتمد (Purchase Order)') }}</h3>
            <button type="button" onclick="document.getElementById('newPoModal').classList.add('hidden')" class="text-gray-400 hover:text-gray-600 text-xl font-bold">&times;</button>
        </div>
        <form action="{{ route('erp.procurement.po.store') }}" method="POST" class="space-y-3 text-xs">
            @csrf
            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('رقم أمر الشراء:') }}</label>
                <input type="text" name="po_no" class="w-full border rounded-lg p-2 font-mono font-bold bg-gray-50" value="PO-{{ date('Ymd') }}-{{ rand(100, 999) }}" required>
            </div>
            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('المورد المعتمد:') }}</label>
                <select name="supplier_id" class="w-full border rounded-lg p-2 bg-gray-50" required>
                    <option value="">{{ t('اختر المورد...') }}</option>
                    @foreach($suppliers as $s)
                        <option value="{{ $s->id }}">{{ $s->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('القيمة التقديرية (د.أ):') }}</label>
                <input type="number" step="0.001" min="0.001" name="total_amount" class="w-full border rounded-lg p-2 font-mono font-bold text-[#1F2E4A]" value="0.000" required>
            </div>
            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('شروط التوريد والملاحظات:') }}</label>
                <textarea name="notes" class="w-full border rounded-lg p-2" rows="2" placeholder="{{ t('ملاحظات إضافية...') }}"></textarea>
            </div>
            <div class="pt-3 border-t flex justify-end gap-2">
                <button type="button" onclick="document.getElementById('newPoModal').classList.add('hidden')" class="px-4 py-2 border rounded-xl font-bold">{{ t('إلغاء') }}</button>
                <button type="submit" class="px-5 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-xl font-bold">{{ t('اعتماد أمر الشراء') }}</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: New GRN -->
<div id="newGrnModal" class="hidden fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4 overflow-y-auto no-print">
    <div class="bg-white rounded-2xl max-w-md w-full p-5 shadow-2xl space-y-4 my-8" dir="{{ $isEn ? 'ltr' : 'rtl' }}">
        <div class="flex justify-between items-center pb-3 border-b">
            <h3 class="text-sm font-black text-[#1F2E4A]">{{ t('تسجيل سند استلام بضاعة وفحص جودة (GRN)') }}</h3>
            <button type="button" onclick="document.getElementById('newGrnModal').classList.add('hidden')" class="text-gray-400 hover:text-gray-600 text-xl font-bold">&times;</button>
        </div>
        <form action="{{ route('erp.procurement.grn.store') }}" method="POST" class="space-y-3 text-xs">
            @csrf
            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('رقم سند الاستلام (GRN):') }}</label>
                <input type="text" name="grn_no" class="w-full border rounded-lg p-2 font-mono font-bold bg-gray-50" value="GRN-{{ date('Ymd') }}-{{ rand(100, 999) }}" required>
            </div>
            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('أمر الشراء المرتبط (PO):') }}</label>
                <select name="purchase_order_id" class="w-full border rounded-lg p-2 bg-gray-50">
                    <option value="">{{ t('(اختياري) ربط بأمر شراء') }}</option>
                    @foreach($purchaseOrders as $po)
                        <option value="{{ $po->id }}">{{ $po->po_no }} - {{ number_format((float) $po->total_amount, 3) }} {{ $currency }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('المورد:') }}</label>
                <select name="supplier_id" class="w-full border rounded-lg p-2 bg-gray-50" required>
                    <option value="">{{ t('اختر المورد...') }}</option>
                    @foreach($suppliers as $s)
                        <option value="{{ $s->id }}">{{ $s->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('رقم إرسالية / بوليصة شحن المورد:') }}</label>
                <input type="text" name="delivery_note_no" class="w-full border rounded-lg p-2 font-mono" placeholder="DN-XXXX">
            </div>
            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('القيمة الفعلية المستلمة (د.أ):') }}</label>
                <input type="number" step="0.001" min="0.001" name="total_received_value" class="w-full border rounded-lg p-2 font-mono font-bold text-emerald-700" value="0.000" required>
            </div>
            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('حالة الفحص والمطابقة:') }}</label>
                <select name="matching_status" class="w-full border rounded-lg p-2 bg-gray-50">
                    <option value="matched">{{ t('مطابق للمواصفات وأمر الشراء') }}</option>
                    <option value="pending">{{ t('قيد الفحص والمطابقة') }}</option>
                    <option value="variance_detected">{{ t('يوجد فروقات (بحاجة لموافقة المدير)') }}</option>
                </select>
            </div>
            <div class="pt-3 border-t flex justify-end gap-2">
                <button type="button" onclick="document.getElementById('newGrnModal').classList.add('hidden')" class="px-4 py-2 border rounded-xl font-bold">{{ t('إلغاء') }}</button>
                <button type="submit" class="px-5 py-2 bg-emerald-700 hover:bg-emerald-800 text-white rounded-xl font-bold">{{ t('تأكيد الاستلام بالمستودع') }}</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Three-Way Matching Variance Comparison Report -->
<div id="matchingReportModal" class="hidden fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4 overflow-y-auto">
    <div id="printableMatchingReport" class="bg-white rounded-2xl max-w-3xl w-full p-6 shadow-2xl space-y-4 my-8" dir="{{ $isEn ? 'ltr' : 'rtl' }}">
        <div class="flex justify-between items-start pb-3 border-b">
            <div>
                <h3 class="text-base font-black text-[#1F2E4A]">{{ t('تقرير المطابقة') }} — {{ t('نظام المطابقة الثلاثية للمشتريات (Three-Way Matching)') }}</h3>
                <p id="mrSubtitle" class="text-xs text-gray-500 mt-0.5 font-mono"></p>
            </div>
            <button type="button" onclick="document.getElementById('matchingReportModal').classList.add('hidden')" class="text-gray-400 hover:text-gray-700 text-xl font-bold no-print">&times;</button>
        </div>

        <!-- 3-Document Comparison Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
            <div class="p-3 rounded-xl border border-gray-200 bg-gray-50 space-y-1">
                <div class="text-[10px] font-bold text-gray-500">{{ t('أمر الشراء (PO)') }}</div>
                <div id="mrPoNo" class="font-mono font-black text-[#1F2E4A]"></div>
                <div id="mrPoDate" class="text-[11px] text-gray-500 font-mono"></div>
                <div id="mrPoTotal" class="font-mono font-black text-sm text-gray-900"></div>
            </div>
            <div class="p-3 rounded-xl border border-gray-200 bg-gray-50 space-y-1">
                <div class="text-[10px] font-bold text-gray-500">{{ t('سند الاستلام (GRN)') }}</div>
                <div id="mrGrnNo" class="font-mono font-black text-[#1F2E4A]"></div>
                <div id="mrGrnDate" class="text-[11px] text-gray-500 font-mono"></div>
                <div id="mrGrnTotal" class="font-mono font-black text-sm text-emerald-700"></div>
            </div>
            <div class="p-3 rounded-xl border border-gray-200 bg-gray-50 space-y-1">
                <div class="text-[10px] font-bold text-gray-500">{{ t('فاتورة المورد') }}</div>
                <div id="mrInvNo" class="font-mono font-black text-[#1F2E4A]"></div>
                <div id="mrInvDate" class="text-[11px] text-gray-500 font-mono"></div>
                <div id="mrInvTotal" class="font-mono font-black text-sm text-gray-900"></div>
            </div>
        </div>

        <!-- Variance Matrix -->
        <div class="overflow-x-auto border rounded-xl">
            <table class="w-full text-start text-xs">
                <thead class="bg-[#1F2E4A] text-white font-bold">
                    <tr>
                        <th class="py-2 px-3">{{ t('المقارنة') }}</th>
                        <th class="py-2 px-3 text-center">{{ t('الكمية') }}</th>
                        <th class="py-2 px-3 text-center">{{ t('سعر الوحدة') }}</th>
                        <th class="py-2 px-3 text-center">{{ t('الفارق') }} ({{ $currency }})</th>
                        <th class="py-2 px-3 text-center">{{ t('الحالة') }}</th>
                    </tr>
                </thead>
                <tbody id="mrVarianceBody" class="divide-y divide-gray-100 font-mono"></tbody>
            </table>
        </div>

        <!-- Line Items Comparison (when PO requisition lines or Invoice items exist) -->
        <div id="mrLinesSection" class="hidden space-y-2">
            <div class="text-xs font-black text-[#1F2E4A]">{{ t('تفاصيل البنود') }}</div>
            <div id="mrLinesBody" class="overflow-x-auto border rounded-xl"></div>
        </div>

        <div id="mrStatusBanner" class="p-3 rounded-xl text-xs font-bold border"></div>

        <div class="pt-3 border-t flex justify-end gap-2 no-print">
            <button type="button" onclick="watheeqPrint('printableMatchingReport', 'a4')" class="px-4 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-xl text-xs font-bold">
                {{ t('طباعة') }}
            </button>
            <button type="button" onclick="document.getElementById('matchingReportModal').classList.add('hidden')" class="px-4 py-2 border rounded-xl text-xs font-bold">
                {{ t('إغلاق') }}
            </button>
        </div>
    </div>
</div>

<script>
    const TWM_LABELS = {
        currency: @json($currency),
        noPo: @json(t('بدون أمر شراء')),
        awaitingInvoice: @json(t('بانتظار وصول فاتورة المورد')),
        matched: @json(t('مطابق 100% (معتمد للصرف)')),
        variance: @json(t('فروقات في السعر/الكمية')),
        poVsGrn: @json(t('أمر الشراء ↔ سند الاستلام')),
        grnVsInv: @json(t('سند الاستلام ↔ فاتورة المورد')),
        poVsInv: @json(t('أمر الشراء ↔ فاتورة المورد')),
        supplier: @json(t('المورد:')),
        warehouse: @json(t('المستودع:')),
        poQty: @json(t('كمية PO')),
        invQty: @json(t('كمية الفاتورة')),
        item: @json(t('البند')),
        qty: @json(t('الكمية')),
        unitPrice: @json(t('سعر الوحدة')),
        total: @json(t('الإجمالي')),
        sourcePo: @json(t('أمر الشراء (PO)')),
        sourceInv: @json(t('فاتورة المورد')),
    };

    function fmtJod(val) {
        if (val === null || val === undefined || val === '') return '—';
        return parseFloat(val).toFixed(3) + ' ' + TWM_LABELS.currency;
    }

    function fmtDiff(val) {
        if (val === null || val === undefined || val === '') return '—';
        const n = parseFloat(val);
        const prefix = n > 0 ? '+' : '';
        return prefix + n.toFixed(3);
    }

    function isZeroDiff(val) {
        return val !== null && val !== undefined && Math.abs(parseFloat(val)) < 0.001;
    }

    function escapeHtml(s) {
        const div = document.createElement('div');
        div.textContent = s == null ? '' : String(s);
        return div.innerHTML;
    }

    function openMatchingReportModal(btn) {
        const r = JSON.parse(btn.getAttribute('data-report') || '{}');

        document.getElementById('mrSubtitle').textContent =
            TWM_LABELS.supplier + ' ' + (r.supplier_name || '—') + ' | ' + TWM_LABELS.warehouse + ' ' + (r.warehouse_name || '—');

        document.getElementById('mrPoNo').textContent = r.po_no || TWM_LABELS.noPo;
        document.getElementById('mrPoDate').textContent = r.po_date || '—';
        document.getElementById('mrPoTotal').textContent = r.po_total !== null ? fmtJod(r.po_total) : '—';

        document.getElementById('mrGrnNo').textContent = r.grn_no || '—';
        document.getElementById('mrGrnDate').textContent = (r.receipt_date || '—') + (r.delivery_note_no && r.delivery_note_no !== '—' ? (' (' + r.delivery_note_no + ')') : '');
        document.getElementById('mrGrnTotal').textContent = fmtJod(r.grn_total);

        document.getElementById('mrInvNo').textContent = r.invoice_no || TWM_LABELS.awaitingInvoice;
        document.getElementById('mrInvDate').textContent = r.invoice_date || '—';
        document.getElementById('mrInvTotal').textContent = r.invoice_total !== null ? fmtJod(r.invoice_total) : '—';

        const comparisons = [
            {
                label: TWM_LABELS.poVsGrn,
                qty: r.po_qty !== null ? r.po_qty : '—',
                unit: r.po_avg_unit_price !== null ? r.po_avg_unit_price : '—',
                diff: r.po_grn_variance,
            },
            {
                label: TWM_LABELS.grnVsInv,
                qty: r.qty_variance !== null ? fmtDiff(r.qty_variance) : (r.inv_qty !== null ? r.inv_qty : '—'),
                unit: r.unit_price_variance !== null ? fmtDiff(r.unit_price_variance) : (r.inv_avg_unit_price !== null ? r.inv_avg_unit_price : '—'),
                diff: r.grn_inv_variance,
            },
            {
                label: TWM_LABELS.poVsInv,
                qty: r.qty_variance !== null ? fmtDiff(r.qty_variance) : '—',
                unit: r.unit_price_variance !== null ? fmtDiff(r.unit_price_variance) : '—',
                diff: r.po_inv_variance,
            },
        ];

        const tbody = document.getElementById('mrVarianceBody');
        tbody.innerHTML = comparisons.map(function (row) {
            const hasDiff = row.diff !== null;
            const zero = isZeroDiff(row.diff);
            const badge = !hasDiff
                ? '<span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px] font-sans font-bold">' + escapeHtml(TWM_LABELS.awaitingInvoice) + '</span>'
                : (zero
                    ? '<span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-sans font-bold">' + escapeHtml(TWM_LABELS.matched) + '</span>'
                    : '<span class="px-2 py-0.5 rounded bg-rose-100 text-rose-800 text-[10px] font-sans font-bold">' + escapeHtml(TWM_LABELS.variance) + '</span>');
            const diffClass = !hasDiff ? 'text-gray-400' : (zero ? 'text-emerald-700 font-bold' : 'text-rose-700 font-black');
            return '<tr>' +
                '<td class="py-2 px-3 font-sans font-bold text-gray-800">' + escapeHtml(row.label) + '</td>' +
                '<td class="py-2 px-3 text-center">' + escapeHtml(row.qty) + '</td>' +
                '<td class="py-2 px-3 text-center">' + escapeHtml(row.unit) + '</td>' +
                '<td class="py-2 px-3 text-center ' + diffClass + '">' + escapeHtml(fmtDiff(row.diff)) + '</td>' +
                '<td class="py-2 px-3 text-center">' + badge + '</td>' +
            '</tr>';
        }).join('');

        const linesSection = document.getElementById('mrLinesSection');
        const linesBody = document.getElementById('mrLinesBody');
        const poLines = Array.isArray(r.po_lines) ? r.po_lines : [];
        const invLines = Array.isArray(r.invoice_lines) ? r.invoice_lines : [];
        if (poLines.length || invLines.length) {
            linesSection.classList.remove('hidden');
            let html = '<table class="w-full text-start text-[11px]"><thead class="bg-gray-100 font-bold"><tr>' +
                '<th class="py-1.5 px-2">' + escapeHtml(TWM_LABELS.item) + '</th>' +
                '<th class="py-1.5 px-2 text-center">' + escapeHtml(TWM_LABELS.qty) + '</th>' +
                '<th class="py-1.5 px-2 text-center">' + escapeHtml(TWM_LABELS.unitPrice) + '</th>' +
                '<th class="py-1.5 px-2 text-center">' + escapeHtml(TWM_LABELS.total) + '</th>' +
                '</tr></thead><tbody class="divide-y">';
            poLines.forEach(function (l) {
                html += '<tr><td class="py-1.5 px-2">' + escapeHtml(TWM_LABELS.sourcePo + ': ' + l.description) + '</td>' +
                    '<td class="py-1.5 px-2 text-center font-mono">' + escapeHtml(l.qty) + '</td>' +
                    '<td class="py-1.5 px-2 text-center font-mono">' + escapeHtml(l.unit_price) + '</td>' +
                    '<td class="py-1.5 px-2 text-center font-mono font-bold">' + escapeHtml(l.total) + '</td></tr>';
            });
            invLines.forEach(function (l) {
                html += '<tr><td class="py-1.5 px-2">' + escapeHtml(TWM_LABELS.sourceInv + ': ' + l.description) + '</td>' +
                    '<td class="py-1.5 px-2 text-center font-mono">' + escapeHtml(l.qty) + '</td>' +
                    '<td class="py-1.5 px-2 text-center font-mono">' + escapeHtml(l.unit_price) + '</td>' +
                    '<td class="py-1.5 px-2 text-center font-mono font-bold">' + escapeHtml(l.total) + '</td></tr>';
            });
            html += '</tbody></table>';
            linesBody.innerHTML = html;
        } else {
            linesSection.classList.add('hidden');
            linesBody.innerHTML = '';
        }

        const banner = document.getElementById('mrStatusBanner');
        if (r.computed_status === 'matched' || r.computed_status === 'approved_with_exception') {
            banner.className = 'p-3 rounded-xl text-xs font-bold border bg-emerald-50 border-emerald-200 text-emerald-800';
            banner.textContent = TWM_LABELS.matched;
        } else if (r.computed_status === 'variance_detected') {
            banner.className = 'p-3 rounded-xl text-xs font-bold border bg-rose-50 border-rose-200 text-rose-800';
            banner.textContent = TWM_LABELS.variance;
        } else {
            banner.className = 'p-3 rounded-xl text-xs font-bold border bg-amber-50 border-amber-200 text-amber-800';
            banner.textContent = TWM_LABELS.awaitingInvoice;
        }

        document.getElementById('matchingReportModal').classList.remove('hidden');
    }
</script>
@endsection
