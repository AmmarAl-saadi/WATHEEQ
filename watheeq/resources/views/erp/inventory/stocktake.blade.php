@extends('layouts.app')

@section('title', t('مطابقة الجرد الفعلي للمخزون | وثيق ERP'))

@section('content')
@php $currency = $tenant->currency ?? 'JOD'; @endphp
<div class="space-y-5 font-sans text-xs" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm flex flex-wrap justify-between items-center gap-4 no-print">
        <div>
            <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A]">{{ t('المخزون والمستودعات') }}</span>
            <h1 class="text-xl font-black text-[#1F2E4A] mt-1">{{ t('مطابقة الجرد الفعلي للمخزون (Stocktaking Reconciliation)') }}</h1>
            <p class="text-xs text-gray-500">{{ t('إدخال الكميات الفعلية، احتساب فروقات العجز والزيادة تلقائياً، وترحيل قيد تسوية المخزون المتوازن') }}</p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <form method="GET" action="{{ route('erp.inventory.stocktake') }}" class="flex items-center gap-2">
                <select name="warehouse" onchange="this.form.submit()" class="p-2 border rounded-lg bg-gray-50 font-bold text-xs">
                    <option value="">{{ t('جميع المستودعات') }}</option>
                    @foreach(($warehouses ?? collect()) as $wh)
                        <option value="{{ $wh }}" {{ ($selectedWarehouse ?? '') === $wh ? 'selected' : '' }}>{{ $wh }}</option>
                    @endforeach
                </select>
            </form>
            <button type="button" onclick="window.watheeqPrint ? window.watheeqPrint('printableStocktakeArea', 'a4') : window.print()" class="px-4 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white font-bold rounded-lg shadow-sm">{{ t('طباعة كشف الجرد (A4)') }}</button>
            <a href="{{ route('erp.reports.stock_ledger') }}" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold rounded-lg border">{{ t('دفتر المخزون') }}</a>
        </div>
    </div>

    <form method="POST" action="{{ route('erp.inventory.stocktake.store') }}" class="bg-white rounded-2xl border shadow-sm p-5 space-y-4">
        @csrf
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <div>
                <label class="block font-bold text-gray-600 mb-1">{{ t('تاريخ الجرد') }}</label>
                <input type="date" name="date" value="{{ old('date', date('Y-m-d')) }}" required class="w-full p-2 border rounded-lg bg-gray-50 font-mono">
            </div>
            <div>
                <label class="block font-bold text-gray-600 mb-1">{{ t('المستودع') }}</label>
                <input type="text" name="warehouse" value="{{ old('warehouse', ($selectedWarehouse ?? '') !== '' ? $selectedWarehouse : t('المستودع الرئيسي')) }}" required class="w-full p-2 border rounded-lg bg-gray-50 font-bold">
            </div>
            <div>
                <label class="block font-bold text-gray-600 mb-1">{{ t('ملاحظات لجنة الجرد') }}</label>
                <input type="text" name="notes" value="{{ old('notes') }}" placeholder="{{ t('جرد نهاية الشهر...') }}" class="w-full p-2 border rounded-lg bg-gray-50">
            </div>
        </div>

        <div id="printableStocktakeArea" class="overflow-x-auto border rounded-xl">
            <table class="w-full text-xs border-collapse">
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
                        <tr class="hover:bg-gray-50">
                            <td class="p-2.5 font-mono font-bold text-[#1F2E4A]">{{ $p->code }}</td>
                            <td class="p-2.5 font-bold text-gray-800">{{ $p->name }}</td>
                            <td class="p-2.5 font-mono text-center">{{ number_format((float) $p->cost_price, 3) }}</td>
                            <td class="p-2.5 font-mono text-center font-bold text-gray-700">{{ $p->quantity }}</td>
                            <td class="p-2 text-center">
                                <input type="number" step="0.001" min="0" name="counted[{{ $p->id }}]" value="{{ $p->quantity }}"
                                    data-sys="{{ $p->quantity }}" data-cost="{{ $p->cost_price }}"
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

        <div class="flex justify-end">
            <button type="submit" class="px-6 py-2.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white font-bold rounded-xl shadow">
                {{ t('اعتماد وترحيل مطابقة الجرد') }}
            </button>
        </div>
    </form>

    @if($history->isNotEmpty())
        <div class="bg-white rounded-2xl border shadow-sm p-4 space-y-3">
            <h2 class="font-black text-sm text-[#1F2E4A]">{{ t('سجل عمليات الجرد المرحّلة') }}</h2>
            <table class="w-full text-xs border-collapse">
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
    @endif
</div>

<script>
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
