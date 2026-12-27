@extends('layouts.app')

@section('title', t('مطابقة الجرد الفعلي للمخزون | وثيق ERP'))

@section('content')
@php
    $currency = $tenant->currency ?? 'JOD';
    $isEn = app()->getLocale() === 'en';
@endphp
<style>
    @media print {
        #printableStocktakeArea input {
            border: none !important;
            background: transparent !important;
            box-shadow: none !important;
        }
    }
</style>
<div class="space-y-5 font-sans text-xs min-w-0 max-w-full" dir="{{ $isEn ? 'ltr' : 'rtl' }}">
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm flex flex-wrap justify-between items-center gap-4 no-print">
        <div>
            <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A]">{{ t('المخزون والمستودعات') }}</span>
            <h1 class="text-xl font-black text-[#1F2E4A] mt-1">{{ t('مطابقة الجرد الفعلي للمخزون (Stocktaking Reconciliation)') }}</h1>
            <p class="text-xs text-gray-500">{{ t('إدخال الكميات الفعلية بالباركود أو يدوياً، احتساب فروقات العجز والزيادة تلقائياً، وترحيل قيد تسوية المخزون المتوازن') }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <form method="GET" action="{{ route('erp.inventory.stocktake') }}" class="flex items-center gap-2">
                <select name="warehouse" onchange="this.form.submit()" class="p-2 border rounded-lg bg-gray-50 font-bold text-xs">
                    <option value="">{{ t('جميع المستودعات') }}</option>
                    @foreach(($warehouses ?? collect()) as $wh)
                        <option value="{{ $wh }}" {{ ($selectedWarehouse ?? '') === $wh ? 'selected' : '' }}>{{ $wh }}</option>
                    @endforeach
                </select>
            </form>
            <button type="button" onclick="watheeqPrint('printableStocktakeArea', 'a4')" class="px-4 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white font-bold rounded-lg shadow-sm inline-flex items-center gap-1.5">
                <i class="bi bi-printer"></i> {{ t('طباعة كشف الجرد (A4)') }}
            </button>
            <a href="{{ route('erp.reports.stock_ledger') }}" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold rounded-lg border">{{ t('دفتر المخزون') }}</a>
        </div>
    </div>

    <!-- Hardware Barcode & Camera Scanner Bar (QA-052, QA-048) -->
    <div class="bg-blue-50/70 p-3 rounded-xl border border-blue-200/80 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3 no-print">
        <div class="flex items-center gap-2">
            <span class="w-2.5 h-2.5 rounded-full bg-emerald-500 animate-pulse"></span>
            <span class="text-xs font-bold text-[#1F2E4A]">{{ t('قارئ الباركود ورمز QR للجرد السريع:') }}</span>
        </div>
        <div class="flex items-center gap-2 w-full sm:w-auto flex-1 sm:max-w-lg">
            <input
                type="text"
                id="stocktakeBarcodeInput"
                placeholder="{{ t('امسح باركود أو رمز الصنف لزيادة الكمية الفعلية +1 تلقائياً...') }}"
                class="w-full bg-white border border-blue-300 rounded-lg px-3 py-1.5 text-xs font-mono font-bold focus:outline-none focus:ring-2 focus:ring-[#1F2E4A]"
                autocomplete="off"
            >
            <button
                type="button"
                onclick="openStocktakeCameraModal()"
                class="px-3 py-1.5 bg-white hover:bg-gray-100 text-gray-700 border border-gray-300 rounded-lg text-xs font-bold whitespace-nowrap inline-flex items-center gap-1 transition"
            >
                <i class="bi bi-camera"></i> {{ t('كاميرا') }}
            </button>
        </div>
    </div>

    <form method="POST" action="{{ route('erp.inventory.stocktake.store') }}" class="bg-white rounded-2xl border shadow-sm p-5 space-y-4">
        @csrf
        <div id="printableStocktakeArea" class="space-y-4">
            <div class="hidden print:block border-b-2 border-[#1F2E4A] pb-2">
                <div class="flex justify-between items-center">
                    <div>
                        <div class="text-base font-black text-[#1F2E4A]">{{ ($isEn && !empty($tenant->name_en)) ? $tenant->name_en : ($tenant->name ?? t('وثيق ERP')) }}</div>
                        <div class="text-xs font-bold text-gray-600">{{ t('مطابقة الجرد الفعلي للمخزون (Stocktaking Reconciliation)') }}</div>
                    </div>
                    <div class="font-mono text-xs text-gray-600">{{ date('Y-m-d') }}</div>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <div>
                    <label class="block font-bold text-gray-600 mb-1 text-start">{{ t('تاريخ الجرد') }}</label>
                    <input type="date" name="date" value="{{ old('date', date('Y-m-d')) }}" required class="w-full p-2 border rounded-lg bg-gray-50 font-mono">
                </div>
                <div>
                    <label class="block font-bold text-gray-600 mb-1 text-start">{{ t('المستودع') }}</label>
                    <input type="text" name="warehouse" value="{{ old('warehouse', ($selectedWarehouse ?? '') !== '' ? $selectedWarehouse : t('المستودع الرئيسي')) }}" required class="w-full p-2 border rounded-lg bg-gray-50 font-bold">
                </div>
                <div>
                    <label class="block font-bold text-gray-600 mb-1 text-start">{{ t('ملاحظات لجنة الجرد') }}</label>
                    <input type="text" name="notes" value="{{ old('notes') }}" placeholder="{{ t('جرد نهاية الشهر...') }}" class="w-full p-2 border rounded-lg bg-gray-50">
                </div>
            </div>

            <div class="overflow-x-auto border rounded-xl w-full max-w-full">
                <table class="w-full text-start text-xs border-collapse">
                    <thead class="bg-[#1F2E4A] text-white font-bold">
                        <tr>
                            <th class="p-2.5">{{ t('الرمز') }}</th>
                            <th class="p-2.5">{{ t('اسم الصنف') }}</th>
                            <th class="p-2.5 text-center">{{ t('سعر التكلفة') }}</th>
                            <th class="p-2.5 text-center">{{ t('رصيد النظام') }}</th>
                            <th class="p-2.5 text-center">{{ t('الكمية الفعلية (الجرد)') }}</th>
                            <th class="p-2.5 text-center">{{ t('الفرق (كمية)') }}</th>
                            <th class="p-2.5 text-center">{{ t('قيمة الفرق') }} ({{ $currency }})</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        @foreach($products as $p)
                            <tr class="hover:bg-gray-50 transition" id="stkRow_{{ $p->id }}">
                                <td class="p-2.5 font-mono font-bold text-[#1F2E4A]">{{ $p->code }}</td>
                                <td class="p-2.5 font-bold text-gray-800">{{ ($isEn && !empty($p->name_en)) ? $p->name_en : $p->name }}</td>
                                <td class="p-2.5 font-mono text-center">{{ number_format((float) $p->cost_price, 3) }}</td>
                                <td class="p-2.5 font-mono text-center font-bold text-gray-700">{{ number_format((float) $p->quantity, 3) }}</td>
                                <td class="p-2 text-center">
                                    <input type="number" step="0.001" min="0" name="counted[{{ $p->id }}]" id="stkCounted_{{ $p->id }}" value="{{ $p->quantity }}"
                                        data-sys="{{ (float) $p->quantity }}" data-cost="{{ (float) $p->cost_price }}"
                                        oninput="recalcStocktakeRow(this, {{ $p->id }})"
                                        class="w-24 p-1.5 border rounded text-center font-mono font-bold bg-amber-50/40">
                                </td>
                                <td class="p-2.5 font-mono text-center font-bold" id="stkDiffQty_{{ $p->id }}">0.000</td>
                                <td class="p-2.5 font-mono text-center font-bold" id="stkDiffVal_{{ $p->id }}">0.000</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="flex justify-end no-print">
            <button type="submit" class="px-6 py-2.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white font-bold rounded-xl shadow">
                {{ t('اعتماد وترحيل مطابقة الجرد') }}
            </button>
        </div>
    </form>

    @if($history->isNotEmpty())
        <div class="bg-white rounded-2xl border shadow-sm p-4 space-y-3 no-print">
            <h2 class="font-black text-sm text-[#1F2E4A]">{{ t('سجل عمليات الجرد المرحّلة') }}</h2>
            <div class="overflow-x-auto w-full max-w-full">
                <table class="w-full text-start text-xs border-collapse">
                    <thead class="bg-gray-100 text-gray-700 font-bold">
                        <tr>
                            <th class="p-2">{{ t('رقم السند') }}</th>
                            <th class="p-2">{{ t('التاريخ') }}</th>
                            <th class="p-2">{{ t('المستودع') }}</th>
                            <th class="p-2 text-center">{{ t('فرق الكمية') }}</th>
                            <th class="p-2 text-center">{{ t('فرق القيمة') }}</th>
                            <th class="p-2 text-center">{{ t('القيد المحاسبي') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        @foreach($history as $h)
                            <tr>
                                <td class="p-2 font-mono font-bold">{{ $h->stocktake_no }}</td>
                                <td class="p-2 font-mono">{{ $h->date }}</td>
                                <td class="p-2">{{ $h->warehouse }}</td>
                                <td class="p-2 font-mono text-center font-bold">{{ number_format((float) $h->total_variance_qty, 3) }}</td>
                                <td class="p-2 font-mono text-center font-bold">{{ number_format((float) $h->total_variance_value, 3) }} {{ $currency }}</td>
                                <td class="p-2 text-center">
                                    @if($h->journal_entry_id)
                                        <button type="button" onclick="openJournalEntryModal('journal', {{ $h->journal_entry_id }}, '{{ $h->stocktake_no }}')" class="px-2.5 py-1 bg-emerald-50 text-emerald-800 hover:bg-emerald-700 hover:text-white border border-emerald-200 rounded text-[11px] font-bold">
                                            {{ t('عرض القيد') }}
                                        </button>
                                    @else
                                        —
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>

<!-- Camera Scanner Modal -->
<div id="stocktakeCameraModal" class="hidden fixed inset-0 z-50 bg-black/70 flex items-center justify-center p-4 no-print">
    <div class="bg-white rounded-2xl max-w-md w-full p-5 space-y-3 shadow-2xl" dir="{{ $isEn ? 'ltr' : 'rtl' }}">
        <div class="flex justify-between items-center border-b pb-2.5">
            <h4 class="font-bold text-sm text-[#1F2E4A]">{{ t('قارئ الكاميرا المباشر للجرد الفعلي') }}</h4>
            <button type="button" onclick="closeStocktakeCameraModal()" class="text-gray-500 hover:text-gray-700 font-bold text-xs">{{ t('[إغلاق]') }}</button>
        </div>
        <div class="bg-black rounded-xl overflow-hidden min-h-[240px] flex items-center justify-center border-2 border-[#1F2E4A] p-1">
            <div id="stocktakeCameraVideo" class="w-full"></div>
        </div>
        <button type="button" onclick="closeStocktakeCameraModal()" class="w-full py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold rounded-lg text-xs">
            {{ t('إيقاف الكاميرا') }}
        </button>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    if (window.WatheeqScanner) {
        WatheeqScanner.init(onStocktakeScanned, 'stocktakeBarcodeInput');
    }
});

function onStocktakeScanned(product) {
    const inp = document.getElementById('stkCounted_' + product.id);
    const tr = document.getElementById('stkRow_' + product.id);
    if (inp && tr) {
        const currentVal = parseFloat(inp.value || '0') || 0;
        const nextVal = Math.round((currentVal + 1) * 1000) / 1000;
        inp.value = nextVal.toFixed(3).replace(/\.?0+$/, '') || '0';
        recalcStocktakeRow(inp, product.id);
        tr.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        tr.classList.add('bg-emerald-100');
        setTimeout(() => tr.classList.remove('bg-emerald-100'), 800);
        WatheeqScanner.playBeep('increment');
        WatheeqScanner.showToast(`${@json(t('تم مسح وجرد:'))} ${product.name} (${inp.value})`, true);
    } else if (window.WatheeqScanner) {
        WatheeqScanner.playBeep('error');
        WatheeqScanner.showToast(`${@json(t('الصنف'))} ${product.name} ${@json(t('غير مدرج في جدول الجرد الحالي'))}`, false);
    }
}

function openStocktakeCameraModal() {
    document.getElementById('stocktakeCameraModal').classList.remove('hidden');
    if (window.WatheeqScanner) {
        WatheeqScanner.startCamera('stocktakeCameraVideo', function (product) {
            closeStocktakeCameraModal();
            onStocktakeScanned(product);
        });
    }
}

function closeStocktakeCameraModal() {
    document.getElementById('stocktakeCameraModal').classList.add('hidden');
    try {
        if (window.WatheeqScanner) WatheeqScanner.stopCamera('stocktakeCameraVideo');
    } catch (_) {}
}

function recalcStocktakeRow(inp, id) {
    const sys = parseFloat(inp.getAttribute('data-sys')) || 0;
    const cost = parseFloat(inp.getAttribute('data-cost')) || 0;
    const actual = parseFloat(inp.value) || 0;
    const dq = actual - sys;
    const dv = dq * cost;
    const qEl = document.getElementById('stkDiffQty_' + id);
    const vEl = document.getElementById('stkDiffVal_' + id);
    if (qEl) {
        qEl.textContent = dq.toFixed(3);
        qEl.className = 'p-2.5 font-mono text-center font-bold ' + (dq > 0 ? 'text-emerald-700' : (dq < 0 ? 'text-rose-700' : 'text-gray-500'));
    }
    if (vEl) {
        vEl.textContent = dv.toFixed(3);
        vEl.className = 'p-2.5 font-mono text-center font-bold ' + (dv > 0 ? 'text-emerald-700' : (dv < 0 ? 'text-rose-700' : 'text-gray-500'));
    }
}
</script>
@endsection
