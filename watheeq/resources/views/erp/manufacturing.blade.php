@extends('layouts.app')

@section('title', t('سند إنتاج وتصنيع | وثيق ERP'))

@section('content')
@php
    $isEn = app()->getLocale() === 'en';
    $currency = $tenant->currency ?? 'JOD';
    $mfgWarehouses = ($warehouses ?? collect());
    if ($mfgWarehouses->isEmpty()) {
        $mfgWarehouses = collect([t('المستودع الرئيسي'), t('مستودع الإنتاج التام')]);
    }
    $mfgProductsJson = ($products ?? collect())->map(fn ($p) => [
        'id' => (int) $p->id,
        'code' => (string) ($p->code ?? ''),
        'name' => (string) ($p->name ?? ''),
        'unit' => (string) ($p->unit ?? 'قطعة'),
        'warehouse' => (string) ($p->warehouse ?? ''),
        'cost_price' => (float) ($p->cost_price ?? 0),
        'quantity' => (float) ($p->quantity ?? 0),
    ])->values();
@endphp
<style>
@media print {
    #watheeqManufacturingPrintArea input,
    #watheeqManufacturingPrintArea select,
    #watheeqManufacturingPrintArea textarea {
        border: none !important;
        background: transparent !important;
        box-shadow: none !important;
        appearance: none !important;
        -webkit-appearance: none !important;
        padding: 1px 2px !important;
    }
}
</style>
<div class="space-y-3 font-sans text-xs min-w-0 max-w-full" dir="{{ $isEn ? 'ltr' : 'rtl' }}">

    <form method="POST" action="{{ route('erp.manufacturing.store') }}" id="watheeqProductionForm">
        @csrf

        <!-- Top Tool Command Ribbon -->
        <div class="bg-white p-2 rounded-xl border border-gray-200 shadow-sm flex flex-wrap items-center justify-between gap-2 no-print">
            <div class="flex items-center gap-1.5 flex-wrap">
                <button type="submit" class="px-4 py-1.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded font-bold shadow-sm transition">
                    {{ t('حفظ وترحيل') }}
                </button>
                <button type="button" onclick="watheeqPrint('watheeqManufacturingPrintArea', 'a4')" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                    {{ t('طباعة') }}
                </button>
                <a href="{{ route('erp.manufacturing') }}" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                    {{ t('جديد') }}
                </a>
                <button type="button" onclick="window.location.reload()" class="px-3 py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-700 rounded font-bold border border-rose-200 transition">
                    {{ t('إلغاء') }}
                </button>
                <button type="button" onclick="exportManufacturingCsv()" class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded font-bold transition">
                    {{ t('إكسل') }}
                </button>
            </div>

            <div class="flex items-center gap-3">
                <span class="px-2.5 py-1 bg-emerald-500 text-white font-bold rounded text-[11px]">
                    {{ t('جديد') }}
                </span>
                <span class="font-bold text-gray-800 text-sm">
                    {{ t('سند إنتاج وتصنيع المواد') }}
                </span>
            </div>
        </div>

        <div id="watheeqManufacturingPrintArea" class="space-y-3 mt-2">
            <!-- Clean Print Header (QA-031) -->
            <div class="hidden print:block border-b-2 border-[#1F2E4A] pb-3 mb-2">
                <div class="flex justify-between items-start">
                    <div>
                        <div class="text-base font-black text-[#1F2E4A]">{{ ($isEn && !empty($tenant->name_en)) ? $tenant->name_en : ($tenant->name ?? '') }}</div>
                        <div class="text-[11px] text-gray-600">{{ t('الرقم الضريبي:') }} <span dir="ltr" class="inline-block font-mono">{{ $tenant->tax_number ?? '—' }}</span></div>
                    </div>
                    <div class="text-end">
                        <div class="text-sm font-black text-[#1F2E4A]">{{ t('سند إنتاج وتصنيع المواد') }}</div>
                        <div class="text-[11px] text-gray-500 font-mono" dir="ltr">{{ date('Y-m-d H:i') }}</div>
                    </div>
                </div>
            </div>

            <!-- Master Document Header Meta Box -->
            <div class="bg-[#F8F9FA] p-3.5 rounded-xl border border-gray-200 shadow-sm space-y-2.5">
                <div class="grid grid-cols-1 md:grid-cols-12 gap-2 items-center">
                    <div class="md:col-span-3 flex items-center gap-2 min-w-0">
                        <span class="w-24 shrink-0 font-bold text-gray-600 text-start">{{ t('رقم السند:') }}</span>
                        <input type="text" name="voucher_no" id="mfgVoucherNo" value="{{ old('voucher_no', 'MFG-' . date('Ymd') . '-' . sprintf('%03d', $nextMfgNo ?? 1)) }}" readonly class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2.5 py-1 font-mono font-bold text-gray-800">
                    </div>

                    <div class="md:col-span-3 flex items-center gap-2 min-w-0">
                        <span class="w-16 shrink-0 font-bold text-gray-600 text-start">{{ t('تاريخه:') }}</span>
                        <input type="date" name="voucher_date" value="{{ old('voucher_date', date('Y-m-d')) }}" required class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1 font-mono text-gray-800">
                    </div>

                    <div class="md:col-span-3 flex items-center gap-2 min-w-0">
                        <span class="w-20 shrink-0 font-bold text-gray-600 text-start">{{ t('مخزن التوريد:') }}</span>
                        <select name="target_warehouse" required class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1 font-bold text-gray-800">
                            @foreach($mfgWarehouses as $wh)
                                <option value="{{ $wh }}" @selected(old('target_warehouse') === $wh)>{{ $wh }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="md:col-span-3 flex items-center gap-2 min-w-0">
                        <span class="w-20 shrink-0 font-bold text-gray-600 text-start">{{ t('مركز التكلفة:') }}</span>
                        <select name="cost_center_id" class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1">
                            <option value="">{{ t('خط الإنتاج العام') }}</option>
                            @foreach($costCenters as $cc)
                                <option value="{{ $cc->id }}" @selected((string) old('cost_center_id') === (string) $cc->id)>{{ $cc->name }} ({{ $cc->code }})</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>

            <!-- Section 1: Output Finished Good (QA-067: Tenant Product Select) -->
            <div class="bg-emerald-50/60 p-3.5 rounded-xl border border-emerald-200 space-y-2.5">
                <span class="font-black text-xs text-emerald-950 flex items-center gap-1.5">
                    <i class="bi bi-box-seam text-emerald-800"></i> {{ t('المادة المصنعة الناتجة (التي سيتم إيداعها بالمخزن كمنتج تام):') }}
                </span>
                <div class="grid grid-cols-1 md:grid-cols-12 gap-2 items-center">
                    <div class="md:col-span-4 flex items-center gap-2 min-w-0">
                        <span class="w-20 shrink-0 font-bold text-emerald-900 text-start">{{ t('المنتج التام:') }}</span>
                        <select name="output_product_id" id="outputProductSelect" onchange="syncOutputProduct()" required class="flex-1 min-w-0 bg-white border border-emerald-300 rounded px-2 py-1 font-bold text-gray-800">
                            <option value="">{{ t('-- اختر المنتج المصنع من دليل الأصناف --') }}</option>
                            @foreach($products as $p)
                                <option value="{{ $p->id }}" data-name="{{ $p->name }}" data-unit="{{ $p->unit ?? 'قطعة' }}" @selected((string) old('output_product_id') === (string) $p->id)>[{{ $p->code }}] {{ $p->name }}</option>
                            @endforeach
                        </select>
                        <input type="hidden" name="output_product_name" id="outputProductName" value="{{ old('output_product_name', '') }}">
                    </div>
                    <div class="md:col-span-2 flex items-center gap-2 min-w-0">
                        <span class="w-16 shrink-0 font-bold text-emerald-900 text-start">{{ t('الكمية:') }}</span>
                        <input type="number" step="0.001" name="output_quantity" id="outputQty" value="{{ old('output_quantity', '1.000') }}" oninput="calculateProductionCost()" min="0.001" required class="flex-1 min-w-0 bg-white border border-emerald-300 rounded px-2 py-1 text-center font-mono font-black text-emerald-800">
                    </div>
                    <div class="md:col-span-2 flex items-center gap-2 min-w-0">
                        <span class="w-16 shrink-0 font-bold text-emerald-900 text-start">{{ t('الوحدة:') }}</span>
                        <select name="output_unit" id="outputUnitSelect" class="flex-1 min-w-0 bg-white border border-emerald-300 rounded px-1.5 py-1 text-xs">
                            <option value="صندوق" @selected(old('output_unit') === 'صندوق')>{{ t('صندوق') }}</option>
                            <option value="كرتونة" @selected(old('output_unit') === 'كرتونة')>{{ t('كرتونة') }}</option>
                            <option value="قطعة" @selected(old('output_unit', 'قطعة') === 'قطعة')>{{ t('قطعة') }}</option>
                            <option value="كيلو" @selected(old('output_unit') === 'كيلو')>{{ t('كيلو') }}</option>
                        </select>
                    </div>
                    <div class="md:col-span-2 flex items-center gap-2 min-w-0">
                        <span class="shrink-0 font-bold text-emerald-900">{{ t('الصلاحية:') }}</span>
                        <input type="date" name="output_expiry" value="{{ old('output_expiry', '') }}" class="flex-1 min-w-0 bg-white border border-emerald-300 rounded px-1 py-1 font-mono text-[10px]">
                    </div>
                    <div class="md:col-span-2 flex items-center gap-2 min-w-0">
                        <span class="shrink-0 font-bold text-emerald-900">Batch:</span>
                        <input type="text" name="output_batch" value="{{ old('output_batch') }}" placeholder="BATCH-2026-A" class="flex-1 min-w-0 bg-white border border-emerald-300 rounded px-1.5 py-1 font-mono text-[11px]">
                    </div>
                </div>
            </div>

            <!-- Section 2: Raw Materials (QA-067: Tenant Product Select) -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden space-y-2 p-3">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b pb-2">
                    <span class="font-black text-xs text-[#1F2E4A] flex items-center gap-1.5">
                        <i class="bi bi-layers text-[#1F2E4A]"></i> {{ t('المواد الخام والمكونات المستهلكة (التي سيتم خصمها من المخازن):') }}
                    </span>
                    <span class="text-[11px] text-gray-500 font-mono">{{ t('خصم مخزني فوري') }}</span>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-start text-xs" id="rawMaterialsTable">
                        <thead class="bg-[#1F2E4A] text-white font-bold text-[11px]">
                            <tr>
                                <th class="py-2 px-2 text-center w-8">#</th>
                                <th class="py-2 px-3 min-w-[220px] text-start">{{ t('المادة الأولية / الخام') }}</th>
                                <th class="py-2 px-2 w-36 text-start">{{ t('المخزن المسحوب منه') }}</th>
                                <th class="py-2 px-2 w-24 text-start">{{ t('الوحدة') }}</th>
                                <th class="py-2 px-2 w-24 text-center">{{ t('الكمية المستهلكة') }}</th>
                                <th class="py-2 px-2 w-24 font-mono text-end">{{ t('تكلفة الوحدة') }}</th>
                                <th class="py-2 px-3 w-28 font-mono text-end">{{ t('إجمالي التكلفة') }}</th>
                                <th class="py-2 px-2 text-center w-10 no-print">{{ t('حذف') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 font-medium" id="rawMaterialRows">
                            <tr class="hover:bg-gray-50/80 transition" id="raw_0">
                                <td class="py-1.5 px-2 text-center font-mono text-gray-400">1</td>
                                <td class="py-1.5 px-2">
                                    <select name="raw[0][product_id]" onchange="onRawProductChange(this)" class="w-full bg-white border border-gray-300 rounded px-2 py-1 font-bold text-gray-800">
                                        <option value="">{{ t('-- اختر مادة خام --') }}</option>
                                        @foreach($products as $p)
                                            <option value="{{ $p->id }}" data-cost="{{ number_format((float) $p->cost_price, 3, '.', '') }}" data-unit="{{ $p->unit ?? 'قطعة' }}" data-warehouse="{{ $p->warehouse ?? '' }}">[{{ $p->code }}] {{ $p->name }} ({{ number_format((float) $p->quantity, 3) }})</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td class="py-1.5 px-2">
                                    <select name="raw[0][warehouse]" class="w-full bg-white border border-gray-300 rounded px-1.5 py-1 text-[11px]">
                                        @foreach($mfgWarehouses as $wh)
                                            <option value="{{ $wh }}">{{ $wh }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td class="py-1.5 px-2">
                                    <select name="raw[0][unit]" class="w-full bg-white border border-gray-300 rounded px-1.5 py-1 text-[11px]">
                                        <option value="كيلو">{{ t('كيلو') }}</option>
                                        <option value="قطعة">{{ t('قطعة') }}</option>
                                        <option value="لتر">{{ t('لتر') }}</option>
                                        <option value="صندوق">{{ t('صندوق') }}</option>
                                    </select>
                                </td>
                                <td class="py-1.5 px-2">
                                    <input type="number" step="0.001" min="0" name="raw[0][qty]" value="" placeholder="0.000" oninput="calculateProductionCost()" class="w-full bg-white border border-gray-300 rounded px-1.5 py-1 text-center font-mono font-bold">
                                </td>
                                <td class="py-1.5 px-2">
                                    <input type="number" step="0.001" min="0" name="raw[0][price]" value="" placeholder="0.000" oninput="calculateProductionCost()" class="w-full bg-white border border-gray-300 rounded px-1.5 py-1 text-end font-mono font-bold">
                                </td>
                                <td class="py-1.5 px-3 text-end font-mono font-bold text-gray-800" id="raw_total_0">0.000</td>
                                <td class="py-1.5 px-2 text-center no-print">
                                    <button type="button" onclick="removeRawRow(0)" class="text-rose-600 hover:text-rose-800 font-bold px-1.5 py-0.5 rounded text-sm">×</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="p-2 border-t border-gray-200 bg-gray-50 flex flex-wrap justify-between items-center gap-2 no-print">
                    <button type="button" onclick="addRawRow()" class="px-3 py-1 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded text-xs font-bold transition">
                        {{ t('+ إضافة مادة خام مستهلكة') }}
                    </button>
                    <span class="text-xs text-gray-500 font-mono">{{ t('مجموع تكلفة المواد الأولية:') }} <span id="dispRawTotal" class="font-bold text-[#1F2E4A]">0.000 {{ $currency }}</span></span>
                </div>
            </div>

            <!-- Section 3: Direct Expenses (QA-067: named fields persisted to backend) -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-3.5 space-y-2.5">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b pb-2">
                    <span class="font-black text-xs text-[#1F2E4A] flex items-center gap-1.5">
                        <i class="bi bi-lightning-charge text-[#1F2E4A]"></i> {{ t('مصاريف التشغيل، الكهرباء، وأجور العمالة المحملة على الإنتاج:') }}
                    </span>
                    <span class="text-[11px] text-gray-500">{{ t('حسابات التكاليف المباشرة') }}</span>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-center">
                    <div class="md:col-span-4 flex items-center gap-2 min-w-0">
                        <span class="w-28 shrink-0 font-bold text-gray-600 text-start">{{ t('أجور عمالة الإنتاج:') }}</span>
                        <input type="number" step="0.001" min="0" name="labor_cost" id="laborExpense" value="{{ old('labor_cost', '0.000') }}" oninput="calculateProductionCost()" class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1 font-mono font-bold text-end">
                    </div>
                    <div class="md:col-span-4 flex items-center gap-2 min-w-0">
                        <span class="w-28 shrink-0 font-bold text-gray-600 text-start">{{ t('طاقة وكهرباء تصنيع:') }}</span>
                        <input type="number" step="0.001" min="0" name="energy_cost" id="energyExpense" value="{{ old('energy_cost', '0.000') }}" oninput="calculateProductionCost()" class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1 font-mono font-bold text-end">
                    </div>
                    <div class="md:col-span-4 flex items-center gap-2 min-w-0">
                        <span class="w-28 shrink-0 font-bold text-gray-600 text-start">{{ t('تغليف ومصاريف أخرى:') }}</span>
                        <input type="number" step="0.001" min="0" name="other_cost" id="otherExpense" value="{{ old('other_cost', '0.000') }}" oninput="calculateProductionCost()" class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1 font-mono font-bold text-end">
                    </div>
                </div>
            </div>

            <!-- Master Totals Summary Box -->
            <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm space-y-3">
                <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-center">
                    <div class="md:col-span-6 space-y-1">
                        <label class="block font-bold text-gray-700">{{ t('ملاحظات خط الإنتاج:') }}</label>
                        <textarea name="notes" rows="2" placeholder="{{ t('ملاحظات خط الإنتاج...') }}" class="w-full bg-gray-50 border border-gray-300 rounded-lg p-2 text-xs"></textarea>
                    </div>

                    <div class="md:col-span-6 bg-[#F8F9FA] p-3.5 rounded-xl border border-gray-200 space-y-2">
                        <div class="flex justify-between items-center text-xs">
                            <span class="font-bold text-gray-600">{{ t('إجمالي تكلفة أمر الإنتاج:') }}</span>
                            <input type="hidden" name="total_cost" id="inputTotalCost" value="0.000">
                            <span class="font-mono font-bold text-emerald-700 text-base" id="dispTotalProductionCost">0.000 {{ $currency }}</span>
                        </div>
                        <div class="border-t border-gray-300 pt-1.5 flex justify-between items-center text-sm">
                            <span class="font-black text-gray-900">{{ t('تكلفة الوحدة الواحدة المصنعة:') }}</span>
                            <input type="hidden" name="unit_cost" id="inputUnitCost" value="0.000">
                            <span class="font-mono font-black text-lg text-[#1F2E4A] bg-[#1F2E4A]/10 px-3 py-0.5 rounded-lg" id="dispUnitCost">0.000 {{ $currency }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </form>

</div>

<script>
    let nextRawRowIndex = 1;
    const mfgCurrency = @json($currency);
    const mfgProducts = @json($mfgProductsJson);
    const mfgWarehouses = @json($mfgWarehouses->values());
    const mfgUnitWord = @json(t('وحدة'));

    function escMfgHtml(v) {
        return String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    document.addEventListener('DOMContentLoaded', function () {
        syncOutputProduct();
        calculateProductionCost();
    });

    function syncOutputProduct() {
        const sel = document.getElementById('outputProductSelect');
        const hiddenName = document.getElementById('outputProductName');
        if (sel && hiddenName && sel.selectedIndex >= 0) {
            const opt = sel.options[sel.selectedIndex];
            hiddenName.value = opt.getAttribute('data-name') || '';
        }
    }

    function onRawProductChange(sel) {
        const opt = sel.options[sel.selectedIndex];
        const tr = sel.closest('tr');
        if (!tr || !opt) return;
        const cost = opt.getAttribute('data-cost');
        const unit = opt.getAttribute('data-unit');
        const wh = opt.getAttribute('data-warehouse');
        const priceEl = tr.querySelector('input[name*="[price]"]');
        if (priceEl && cost !== null && cost !== '') {
            priceEl.value = Number(cost).toFixed(3);
        }
        const unitEl = tr.querySelector('select[name*="[unit]"]');
        if (unitEl && unit) {
            const exists = Array.from(unitEl.options).some(o => o.value === unit);
            if (exists) unitEl.value = unit;
        }
        const whEl = tr.querySelector('select[name*="[warehouse]"]');
        if (whEl && wh) {
            const exists = Array.from(whEl.options).some(o => o.value === wh);
            if (exists) whEl.value = wh;
        }
        calculateProductionCost();
    }

    function calculateProductionCost() {
        let rawTotal = 0;
        const rows = document.querySelectorAll('#rawMaterialRows tr');
        rows.forEach(function (row) {
            const qtyInput = row.querySelector('input[name*="[qty]"]');
            const priceInput = row.querySelector('input[name*="[price]"]');
            const qty = parseFloat(qtyInput ? qtyInput.value : 0) || 0;
            const price = parseFloat(priceInput ? priceInput.value : 0) || 0;
            const rowTotal = qty * price;
            rawTotal += rowTotal;
            const totalCell = row.querySelector('td[id^="raw_total_"]');
            if (totalCell) {
                totalCell.innerText = rowTotal.toFixed(3);
            }
        });

        const labor = parseFloat(document.getElementById('laborExpense').value) || 0;
        const energy = parseFloat(document.getElementById('energyExpense').value) || 0;
        const other = parseFloat(document.getElementById('otherExpense').value) || 0;
        const totalExpenses = labor + energy + other;

        const grandCost = rawTotal + totalExpenses;
        const outputQty = parseFloat(document.getElementById('outputQty').value) || 1;
        const unitCost = outputQty > 0 ? (grandCost / outputQty) : 0;

        document.getElementById('dispRawTotal').innerText = rawTotal.toFixed(3) + ' ' + mfgCurrency;
        document.getElementById('dispTotalProductionCost').innerText = grandCost.toFixed(3) + ' ' + mfgCurrency;
        document.getElementById('inputTotalCost').value = grandCost.toFixed(3);

        // QA-116: Dynamic currency with proper spacing
        document.getElementById('dispUnitCost').innerText = unitCost.toFixed(3) + ' ' + mfgCurrency + ' / ' + mfgUnitWord;
        document.getElementById('inputUnitCost').value = unitCost.toFixed(3);
    }

    function addRawRow() {
        const tbody = document.getElementById('rawMaterialRows');
        const idx = nextRawRowIndex++;
        const rowNum = tbody.querySelectorAll('tr').length + 1;
        const prodOpts = `<option value="">${escMfgHtml(@json(t('-- اختر مادة خام --')))}</option>` + mfgProducts.map(p =>
            `<option value="${Number(p.id)}" data-cost="${Number(p.cost_price).toFixed(3)}" data-unit="${escMfgHtml(p.unit)}" data-warehouse="${escMfgHtml(p.warehouse)}">[${escMfgHtml(p.code)}] ${escMfgHtml(p.name)} (${Number(p.quantity).toFixed(3)})</option>`
        ).join('');
        const whOpts = mfgWarehouses.map(w => `<option value="${escMfgHtml(w)}">${escMfgHtml(w)}</option>`).join('');

        const newRow = document.createElement('tr');
        newRow.className = 'hover:bg-gray-50/80 transition';
        newRow.id = 'raw_' + idx;
        newRow.innerHTML = `
            <td class="py-1.5 px-2 text-center font-mono text-gray-400">${rowNum}</td>
            <td class="py-1.5 px-2">
                <select name="raw[${idx}][product_id]" onchange="onRawProductChange(this)" class="w-full bg-white border border-gray-300 rounded px-2 py-1 font-bold text-gray-800">
                    ${prodOpts}
                </select>
            </td>
            <td class="py-1.5 px-2">
                <select name="raw[${idx}][warehouse]" class="w-full bg-white border border-gray-300 rounded px-1.5 py-1 text-[11px]">
                    ${whOpts}
                </select>
            </td>
            <td class="py-1.5 px-2">
                <select name="raw[${idx}][unit]" class="w-full bg-white border border-gray-300 rounded px-1.5 py-1 text-[11px]">
                    <option value="كيلو">${escMfgHtml(@json(t('كيلو')))}</option>
                    <option value="قطعة">${escMfgHtml(@json(t('قطعة')))}</option>
                    <option value="لتر">${escMfgHtml(@json(t('لتر')))}</option>
                    <option value="صندوق">${escMfgHtml(@json(t('صندوق')))}</option>
                </select>
            </td>
            <td class="py-1.5 px-2">
                <input type="number" step="0.001" min="0" name="raw[${idx}][qty]" value="" placeholder="0.000" oninput="calculateProductionCost()" class="w-full bg-white border border-gray-300 rounded px-1.5 py-1 text-center font-mono font-bold">
            </td>
            <td class="py-1.5 px-2">
                <input type="number" step="0.001" min="0" name="raw[${idx}][price]" value="" placeholder="0.000" oninput="calculateProductionCost()" class="w-full bg-white border border-gray-300 rounded px-1.5 py-1 text-end font-mono font-bold">
            </td>
            <td class="py-1.5 px-3 text-end font-mono font-bold text-gray-800" id="raw_total_${idx}">0.000</td>
            <td class="py-1.5 px-2 text-center no-print">
                <button type="button" onclick="removeRawRow(${idx})" class="text-rose-600 hover:text-rose-800 font-bold px-1.5 py-0.5 rounded text-sm">×</button>
            </td>
        `;
        tbody.appendChild(newRow);
        calculateProductionCost();
    }

    function removeRawRow(idx) {
        const rows = document.querySelectorAll('#rawMaterialRows tr');
        if (rows.length > 1) {
            const rowEl = document.getElementById('raw_' + idx);
            if (rowEl) rowEl.remove();
            calculateProductionCost();
        } else {
            alert(@json(t('يجب الإبقاء على مادة خام واحدة على الأقل في سند التصنيع.')));
        }
    }

    function exportManufacturingCsv() {
        const voucherNo = document.getElementById('mfgVoucherNo')?.value || 'MFG';
        const outputName = document.getElementById('outputProductName')?.value || '';
        const outputQty = document.getElementById('outputQty')?.value || '0';
        const totalCost = document.getElementById('inputTotalCost')?.value || '0.000';
        const unitCost = document.getElementById('inputUnitCost')?.value || '0.000';

        const lines = [
            ['Voucher', 'Output Product', 'Output Qty', 'Total Cost', 'Unit Cost'].join(','),
            [voucherNo, '"' + outputName.replace(/"/g, '""') + '"', outputQty, totalCost, unitCost].join(','),
            '',
            ['Raw Material', 'Warehouse', 'Unit', 'Qty', 'Unit Price', 'Total'].join(',')
        ];

        document.querySelectorAll('#rawMaterialRows tr').forEach(function (row) {
            const name = row.querySelector('input[name*="[name]"]')?.value || '';
            const wh = row.querySelector('select[name*="[warehouse]"]')?.value || '';
            const unit = row.querySelector('select[name*="[unit]"]')?.value || '';
            const qty = row.querySelector('input[name*="[qty]"]')?.value || '0.000';
            const price = row.querySelector('input[name*="[price]"]')?.value || '0.000';
            const tot = row.querySelector('td[id^="raw_total_"]')?.innerText || '0.000';
            lines.push(['"' + name.replace(/"/g, '""') + '"', '"' + wh.replace(/"/g, '""') + '"', unit, qty, price, tot].join(','));
        });

        const blob = new Blob(["\uFEFF" + lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = voucherNo + '.csv';
        document.body.appendChild(link);
        link.click();
        link.remove();
        URL.revokeObjectURL(url);
    }
</script>
@endsection
