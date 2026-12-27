@extends('layouts.app')

@section('title', t('التكاليف الاستيرادية (Import Landed Costing)') . ' | وثيق ERP')

@section('content')
@php
    $isEn = app()->getLocale() === 'en';
    $currency = $tenant->currency ?? 'JOD';
@endphp
<div class="space-y-5 font-sans text-xs min-w-0 max-w-full" dir="{{ $isEn ? 'ltr' : 'rtl' }}">
    <!-- Header Bar -->
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-4 no-print">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2 mb-1">
                <span class="px-2.5 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A] border border-[#1F2E4A]/20">{{ t('المشتريات والاستيراد — IAS 2') }}</span>
            </div>
            <h1 class="text-xl font-black text-[#1F2E4A]">{{ t('التكاليف الاستيرادية (Import Landed Costing)') }}</h1>
            <p class="text-xs text-gray-500 mt-0.5">{{ t('رسملة الشحن والجمارك والتخليص وتوزيعها نسبياً على تكلفة أصناف فاتورة الشراء وترحيل ذمة المورد والأستاذ العام') }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" onclick="watheeqPrint('printableLandedCosts', 'a4')" class="px-4 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-xl text-xs font-bold shadow-sm transition inline-flex items-center gap-1.5">
                <i class="bi bi-printer"></i> {{ t('طباعة السجل (A4)') }}
            </button>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <!-- Left Form Card -->
        <div class="lg:col-span-4 no-print">
            <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
                <div class="px-4 py-3 bg-[#1F2E4A] text-white font-bold text-xs flex items-center gap-2">
                    <i class="bi bi-box-seam"></i>
                    <span>{{ t('إضافة ملف تكلفة استيرادية') }}</span>
                </div>
                <form method="POST" action="{{ route('erp.landed_costs.store') }}" class="p-4 space-y-3">
                    @csrf
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('رقم المرجع / البيان الجمركي') }} *</label>
                        <input type="text" name="reference_no" value="{{ old('reference_no', 'IMP-' . date('Ymd') . '-' . sprintf('%03d', ($records->count() ?? 0) + 1)) }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 font-mono font-bold bg-gray-50 focus:outline-none focus:ring-1 focus:ring-[#1F2E4A]" placeholder="IMP-2026-001" required>
                    </div>

                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('ربط بفاتورة مشتريات (لتوزيع التكلفة على الأصناف)') }}</label>
                        <select name="invoice_id" id="lcInvoiceSelect" onchange="onLcInvoiceChange(this)" class="w-full border border-gray-300 rounded-lg px-2.5 py-2 bg-gray-50 font-semibold">
                            <option value="">{{ t('— اختياري: اختر فاتورة مشتريات —') }}</option>
                            @foreach(($purchaseInvoices ?? collect()) as $pi)
                                <option value="{{ $pi->id }}" data-fob="{{ number_format((float) $pi->subtotal, 3, '.', '') }}" data-contact="{{ $pi->contact_id }}" data-supplier="{{ $pi->contact_name }}" @selected((string) old('invoice_id') === (string) $pi->id)>
                                    {{ $pi->invoice_no }} — {{ $pi->contact_name }} ({{ number_format((float) $pi->subtotal, 3) }} {{ $currency }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    @if(($purchaseOrders ?? collect())->isNotEmpty())
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('ربط بأمر شراء (PO)') }}</label>
                        <select name="po_id" class="w-full border border-gray-300 rounded-lg px-2.5 py-2 bg-gray-50">
                            <option value="">{{ t('— اختياري: اختر أمر شراء —') }}</option>
                            @foreach($purchaseOrders as $po)
                                <option value="{{ $po->id }}" @selected((string) old('po_id') === (string) $po->id)>{{ $po->po_no }} ({{ number_format((float) $po->total_amount, 3) }} {{ $currency }})</option>
                            @endforeach
                        </select>
                    </div>
                    @endif

                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('المورد / شركة التخليص (لترحيل ذمة AP)') }}</label>
                        <select name="contact_id" id="lcSupplierSelect" onchange="onLcSupplierChange(this)" class="w-full border border-gray-300 rounded-lg px-2.5 py-2 bg-gray-50 font-semibold">
                            <option value="">{{ t('— اختر مورداً من الدليل —') }}</option>
                            @foreach(($suppliers ?? collect()) as $sup)
                                <option value="{{ $sup->id }}" data-name="{{ $sup->name }}" @selected((string) old('contact_id') === (string) $sup->id)>
                                    {{ $sup->code }} — {{ $sup->name }}
                                </option>
                            @endforeach
                        </select>
                        <input type="text" name="supplier_name" id="lcSupplierName" value="{{ old('supplier_name') }}" placeholder="{{ t('أو اكتب اسم المورد / المخلّص الجمركي...') }}" class="w-full mt-1.5 border border-gray-300 rounded-lg px-3 py-1.5 bg-white text-[11px]">
                    </div>

                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label class="block font-bold text-gray-700 mb-1">{{ t('قيمة البضاعة (FOB)') }} *</label>
                            <input type="number" step="0.001" min="0" name="fob_amount" id="lcFob" value="{{ old('fob_amount', '0.000') }}" oninput="recalcLcPreview()" class="w-full border border-gray-300 rounded-lg px-2.5 py-2 font-mono font-bold bg-gray-50" required>
                        </div>
                        <div>
                            <label class="block font-bold text-gray-700 mb-1">{{ t('الشحن') }}</label>
                            <input type="number" step="0.001" min="0" name="freight_cost" id="lcFreight" value="{{ old('freight_cost', '0.000') }}" oninput="recalcLcPreview()" class="w-full border border-gray-300 rounded-lg px-2.5 py-2 font-mono bg-gray-50">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label class="block font-bold text-gray-700 mb-1">{{ t('الرسوم الجمركية') }}</label>
                            <input type="number" step="0.001" min="0" name="customs_duty" id="lcCustoms" value="{{ old('customs_duty', '0.000') }}" oninput="recalcLcPreview()" class="w-full border border-gray-300 rounded-lg px-2.5 py-2 font-mono bg-gray-50">
                        </div>
                        <div>
                            <label class="block font-bold text-gray-700 mb-1">{{ t('مصاريف التخليص') }}</label>
                            <input type="number" step="0.001" min="0" name="clearance_fees" id="lcClearance" value="{{ old('clearance_fees', '0.000') }}" oninput="recalcLcPreview()" class="w-full border border-gray-300 rounded-lg px-2.5 py-2 font-mono bg-gray-50">
                        </div>
                    </div>

                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 flex justify-between items-center font-bold">
                        <span class="text-gray-600">{{ t('إجمالي التكلفة الواصلة:') }}</span>
                        <span id="lcTotalPreview" class="font-mono text-sm font-black text-[#1F2E4A]">0.000 {{ $currency }}</span>
                    </div>

                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('ملاحظات') }}</label>
                        <textarea name="notes" class="w-full border border-gray-300 rounded-lg px-3 py-2 bg-gray-50" rows="2">{{ old('notes') }}</textarea>
                    </div>

                    <button type="submit" class="w-full py-2.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-xl font-bold shadow-sm transition">
                        {{ t('حفظ وتوزيع التكلفة وترحيل القيد') }}
                    </button>
                </form>
            </div>
        </div>

        <!-- Right Table Card -->
        <div class="lg:col-span-8">
            <div id="printableLandedCosts" class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
                <div class="px-4 py-3 border-b bg-gray-50 flex justify-between items-center">
                    <h2 class="font-black text-sm text-[#1F2E4A]">{{ t('سجل التكاليف الاستيرادية') }}</h2>
                    <span class="font-mono text-xs text-gray-500">{{ t('العدد:') }} {{ count($records) }}</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-start text-xs">
                        <thead class="bg-[#1F2E4A] text-white font-bold">
                            <tr>
                                <th class="py-2.5 px-3">{{ t('المرجع') }}</th>
                                <th class="py-2.5 px-3">{{ t('المورد') }}</th>
                                <th class="py-2.5 px-3 text-end font-mono">FOB</th>
                                <th class="py-2.5 px-3 text-end font-mono">{{ t('الشحن') }}</th>
                                <th class="py-2.5 px-3 text-end font-mono">{{ t('الجمارك') }}</th>
                                <th class="py-2.5 px-3 text-end font-mono">{{ t('التخليص') }}</th>
                                <th class="py-2.5 px-3 text-end font-mono">{{ t('الإجمالي الواصل') }}</th>
                                <th class="py-2.5 px-3 text-center">{{ t('الحالة') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse($records as $r)
                            <tr class="hover:bg-gray-50 transition">
                                <td class="py-2.5 px-3 font-mono font-bold text-[#1F2E4A]">
                                    <div>{{ $r->reference_no }}</div>
                                    @if(!empty($r->notes))
                                        <div class="text-[10px] font-sans font-normal text-gray-500">{{ $r->notes }}</div>
                                    @endif
                                </td>
                                <td class="py-2.5 px-3 font-semibold text-gray-800">{{ $r->supplier_name ?? '—' }}</td>
                                <td class="py-2.5 px-3 text-end font-mono">{{ number_format((float) $r->fob_amount, 3) }}</td>
                                <td class="py-2.5 px-3 text-end font-mono">{{ number_format((float) $r->freight_cost, 3) }}</td>
                                <td class="py-2.5 px-3 text-end font-mono">{{ number_format((float) $r->customs_duty, 3) }}</td>
                                <td class="py-2.5 px-3 text-end font-mono">{{ number_format((float) $r->clearance_fees, 3) }}</td>
                                <td class="py-2.5 px-3 text-end font-mono font-black text-[#1F2E4A]">{{ number_format((float) $r->total_landed_cost, 3) }} {{ $currency }}</td>
                                <td class="py-2.5 px-3 text-center">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">{{ t('موزعة ومرحّلة') }}</span>
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="8" class="text-center text-gray-400 py-8">{{ t('لا توجد سجلات استيرادية بعد.') }}</td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    const lcCurrency = @json($currency);

    function onLcInvoiceChange(sel) {
        const opt = sel.options[sel.selectedIndex];
        if (!opt || !opt.value) return;
        const fob = opt.getAttribute('data-fob');
        const contactId = opt.getAttribute('data-contact');
        const supName = opt.getAttribute('data-supplier');
        if (fob) document.getElementById('lcFob').value = fob;
        if (contactId) {
            const supSel = document.getElementById('lcSupplierSelect');
            if (supSel) supSel.value = contactId;
        }
        if (supName) {
            document.getElementById('lcSupplierName').value = supName;
        }
        recalcLcPreview();
    }

    function onLcSupplierChange(sel) {
        const opt = sel.options[sel.selectedIndex];
        if (opt && opt.value) {
            document.getElementById('lcSupplierName').value = opt.getAttribute('data-name') || '';
        }
    }

    function recalcLcPreview() {
        const v = (id) => parseFloat(document.getElementById(id)?.value || '0') || 0;
        const tot = v('lcFob') + v('lcFreight') + v('lcCustoms') + v('lcClearance');
        const el = document.getElementById('lcTotalPreview');
        if (el) el.textContent = tot.toFixed(3) + ' ' + lcCurrency;
    }

    document.addEventListener('DOMContentLoaded', recalcLcPreview);
</script>
@endsection
