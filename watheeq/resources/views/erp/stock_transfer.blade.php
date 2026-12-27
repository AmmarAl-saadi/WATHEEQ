@extends('layouts.app')

@section('title', t('إرسالية داخلية ومناقلة بين المخازن | وثيق ERP'))

@section('content')
@php
    $isEn = app()->getLocale() === 'en';
    $defaultWhList = [
        'المستودع الرئيسي',
        'مستودع المعرض / صالة العرض',
        'مستودع الفرع الثاني',
    ];
    $transferWarehouses = array_values(array_unique(array_merge($warehouses ?? [], $defaultWhList)));
    $defaultFrom = old('from_warehouse', $transferWarehouses[0] ?? 'المستودع الرئيسي');
    $defaultTo = old('to_warehouse', $transferWarehouses[1] ?? 'مستودع المعرض / صالة العرض');
    $productsPayload = ($products ?? collect())->map(fn ($p) => [
        'id' => (int) $p->id,
        'code' => (string) ($p->code ?? ''),
        'barcode' => (string) ($p->barcode ?? ''),
        'name' => (string) ($p->name ?? ''),
        'unit' => (string) ($p->unit ?? 'قطعة'),
        'qty' => (float) ($p->quantity ?? 0),
    ])->values();
@endphp
<style>
    @media print {
        #printableTransferArea input,
        #printableTransferArea select,
        #printableTransferArea textarea {
            border: none !important;
            background: transparent !important;
            appearance: none !important;
            -webkit-appearance: none !important;
            padding: 0 2px !important;
            box-shadow: none !important;
        }
    }
</style>
<div class="space-y-3 font-sans text-xs min-w-0 max-w-full" dir="{{ $isEn ? 'ltr' : 'rtl' }}">

    <form method="POST" action="{{ route('erp.transfers.store') }}" id="watheeqTransferForm">
        @csrf

        <!-- Top Tool Command Ribbon -->
        <div class="bg-white p-2.5 rounded-xl border border-gray-200 shadow-sm flex flex-wrap items-center justify-between gap-2 no-print">
            <div class="flex items-center gap-1.5 flex-wrap">
                <button type="submit" class="px-4 py-1.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded font-bold shadow-sm transition inline-flex items-center gap-1">
                    <i class="bi bi-check2-circle"></i> {{ t('حفظ وترحيل') }}
                </button>
                <a href="{{ route('erp.reports.stock_ledger') }}" class="px-3 py-1.5 bg-sky-50 hover:bg-sky-100 text-sky-800 rounded font-bold border border-sky-200 transition">
                    {{ t('دفتر المخزون') }}
                </a>
                <button type="button" onclick="watheeqPrint('printableTransferArea', 'a4')" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition inline-flex items-center gap-1">
                    <i class="bi bi-printer"></i> {{ t('طباعة') }}
                </button>
                <a href="{{ route('erp.transfers') }}" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                    {{ t('جديد') }}
                </a>
                <a href="{{ route('erp.attachments') }}" target="_blank" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                    {{ t('مرفقات') }}
                </a>
            </div>

            <div class="flex items-center gap-2">
                <span class="px-2.5 py-1 bg-emerald-600 text-white font-bold rounded text-[11px]">
                    {{ t('جديد') }}
                </span>
                <span class="font-bold text-gray-800 text-sm">
                    {{ t('إرسالية مناقلة داخلية بين المخازن') }}
                </span>
            </div>
        </div>

        <div id="printableTransferArea" class="space-y-3 mt-3">
            <!-- Print-only Company Letterhead -->
            <div class="hidden print:block border-b-2 border-[#1F2E4A] pb-2 mb-2">
                <div class="flex justify-between items-center">
                    <div>
                        <div class="text-base font-black text-[#1F2E4A]">{{ ($isEn && !empty($tenant->name_en)) ? $tenant->name_en : ($tenant->name ?? t('وثيق ERP')) }}</div>
                        <div class="text-xs font-bold text-gray-600">{{ t('إرسالية مناقلة داخلية بين المخازن') }}</div>
                    </div>
                    <div class="text-end font-mono text-xs text-gray-600">{{ date('Y-m-d') }}</div>
                </div>
            </div>

            <!-- Master Meta Box (min-w-0 everywhere to eliminate 785px +31px overflow — QA-038) -->
            <div class="bg-[#F8F9FA] p-3.5 rounded-xl border border-gray-200 shadow-sm space-y-2.5">
                <div class="grid grid-cols-1 md:grid-cols-12 gap-2.5 items-center">
                    <div class="md:col-span-3 flex items-center gap-2 min-w-0">
                        <span class="w-20 shrink-0 font-bold text-gray-600 text-start">{{ t('رقم السند:') }}</span>
                        <input type="text" name="transfer_no" value="{{ old('transfer_no', 'TRF-' . date('Ymd') . '-' . sprintf('%03d', $nextTransferNo ?? 1)) }}" readonly class="flex-1 min-w-0 w-full bg-white border border-gray-300 rounded px-2 py-1.5 font-mono font-bold text-gray-800">
                    </div>

                    <div class="md:col-span-3 flex items-center gap-2 min-w-0">
                        <span class="w-16 shrink-0 font-bold text-gray-600 text-start">{{ t('تاريخه:') }}</span>
                        <input type="date" name="transfer_date" value="{{ old('transfer_date', date('Y-m-d')) }}" required class="flex-1 min-w-0 w-full bg-white border border-gray-300 rounded px-2 py-1.5 font-mono text-gray-800">
                    </div>

                    <div class="md:col-span-3 flex items-center gap-2 min-w-0">
                        <span class="w-20 shrink-0 font-bold text-gray-600 text-start">{{ t('من مخزن:') }}</span>
                        <select name="from_warehouse" required class="flex-1 min-w-0 w-full max-w-full bg-white border border-gray-300 rounded px-2 py-1.5 font-bold text-gray-800">
                            @foreach($transferWarehouses as $wName)
                                <option value="{{ $wName }}" @selected($defaultFrom === $wName)>{{ $wName }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="md:col-span-3 flex items-center gap-2 min-w-0">
                        <span class="w-20 shrink-0 font-bold text-gray-600 text-start">{{ t('إلى مخزن:') }}</span>
                        <select name="to_warehouse" required class="flex-1 min-w-0 w-full max-w-full bg-white border border-gray-300 rounded px-2 py-1.5 font-bold text-gray-800">
                            @foreach($transferWarehouses as $wName)
                                <option value="{{ $wName }}" @selected($defaultTo === $wName)>{{ $wName }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-12 gap-2.5 items-center">
                    <div class="md:col-span-4 flex items-center gap-2 min-w-0">
                        <span class="w-20 shrink-0 font-bold text-gray-600 text-start">{{ t('مركز التكلفة:') }}</span>
                        <select name="cost_center_id" class="flex-1 min-w-0 w-full bg-white border border-gray-300 rounded px-2 py-1.5">
                            <option value="">{{ t('بدون مركز تكلفة محدد') }}</option>
                            @foreach($costCenters as $cc)
                                <option value="{{ $cc->id }}" @selected((string) old('cost_center_id') === (string) $cc->id)>{{ $cc->name }} ({{ $cc->code }})</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="md:col-span-4 flex items-center gap-2 min-w-0">
                        <span class="w-20 shrink-0 font-bold text-gray-600 text-start">{{ t('سند يدوي:') }}</span>
                        <input type="text" name="manual_ref" value="{{ old('manual_ref') }}" placeholder="{{ t('رقم السند اليدوي إن وجد...') }}" class="flex-1 min-w-0 w-full bg-white border border-gray-300 rounded px-2 py-1.5 font-mono">
                    </div>

                    <div class="md:col-span-4 flex items-center gap-2 min-w-0">
                        <span class="w-20 shrink-0 font-bold text-gray-600 text-start">{{ t('سائق النقل:') }}</span>
                        <input type="text" name="driver_name" value="{{ old('driver_name') }}" placeholder="{{ t('اسم السائق أو مندوب التحويل...') }}" class="flex-1 min-w-0 w-full bg-white border border-gray-300 rounded px-2 py-1.5">
                    </div>
                </div>
            </div>

            <!-- Master Items Table (Searchable Product Select + Auto-Sync Code/Unit — QA-051, QA-096) -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
                <div class="overflow-x-auto w-full max-w-full">
                    <table class="w-full text-start text-xs" id="transferTable">
                        <thead class="bg-[#1F2E4A] text-white font-bold text-[11px]">
                            <tr>
                                <th class="py-2.5 px-2 text-center w-8">#</th>
                                <th class="py-2.5 px-2 min-w-[230px]">{{ t('الصنف / المادة المنقولة') }}</th>
                                <th class="py-2.5 px-2 w-28">{{ t('رقم المادة') }}</th>
                                <th class="py-2.5 px-2 w-24">{{ t('الوحدة') }}</th>
                                <th class="py-2.5 px-2 w-24 text-center">{{ t('الكمية المنقولة') }}</th>
                                <th class="py-2.5 px-2 w-28 text-center font-mono">{{ t('تاريخ الصلاحية') }}</th>
                                <th class="py-2.5 px-2 min-w-[130px]">{{ t('ملاحظات المادة') }}</th>
                                <th class="py-2.5 px-2 text-center w-10 no-print">{{ t('حذف') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 font-medium" id="transferRows">
                            <tr class="hover:bg-gray-50/80 transition" id="trf_row_0">
                                <td class="py-1.5 px-2 text-center font-mono text-gray-400 row-seq">1</td>
                                <td class="py-1.5 px-2">
                                    <select name="items[0][product_id]" onchange="onTransferProductSelect(0, this)" required class="w-full min-w-0 bg-white border border-gray-300 rounded px-2 py-1 font-bold text-gray-800">
                                        <option value="">{{ t('— اختر الصنف من المستودع —') }}</option>
                                        @foreach($products as $prod)
                                            <option value="{{ $prod->id }}" data-code="{{ $prod->code }}" data-name="{{ $prod->name }}" data-unit="{{ $prod->unit ?? 'قطعة' }}" data-qty="{{ (float) $prod->quantity }}">
                                                {{ $prod->code }} — {{ $prod->name }} ({{ t('متاح:') }} {{ rtrim(rtrim(number_format((float) $prod->quantity, 3, '.', ''), '0'), '.') }})
                                            </option>
                                        @endforeach
                                    </select>
                                    <input type="hidden" name="items[0][name]" id="trf_name_0" value="">
                                </td>
                                <td class="py-1.5 px-2">
                                    <input type="text" name="items[0][code]" id="trf_code_0" placeholder="{{ t('رقم المادة') }}" class="w-full bg-gray-50 border border-gray-300 rounded px-1.5 py-1 font-mono text-[11px]">
                                </td>
                                <td class="py-1.5 px-2">
                                    <select name="items[0][unit]" id="trf_unit_0" class="w-full bg-white border border-gray-300 rounded px-1.5 py-1 text-[11px]">
                                        <option value="قطعة">{{ t('قطعة') }}</option>
                                        <option value="صندوق">{{ t('صندوق') }}</option>
                                        <option value="كيلو">{{ t('كيلو') }}</option>
                                        <option value="متر">{{ t('متر') }}</option>
                                    </select>
                                </td>
                                <td class="py-1.5 px-2">
                                    <input type="number" step="0.001" name="items[0][qty]" value="1" min="0.001" required class="w-full bg-white border border-gray-300 rounded px-1.5 py-1 text-center font-mono font-bold">
                                </td>
                                <td class="py-1.5 px-2">
                                    <input type="date" name="items[0][expiry_date]" value="" class="w-full bg-white border border-gray-300 rounded px-1 py-1 font-mono text-[10px]">
                                </td>
                                <td class="py-1.5 px-2">
                                    <input type="text" name="items[0][notes]" placeholder="{{ t('ملاحظات...') }}" class="w-full bg-white border border-gray-300 rounded px-2 py-1 text-[11px]">
                                </td>
                                <td class="py-1.5 px-2 text-center no-print">
                                    <button type="button" onclick="removeTransferRow(0)" class="text-rose-600 hover:text-rose-800 font-bold px-1.5 py-0.5 rounded text-sm">&times;</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="p-2 border-t border-gray-200 bg-gray-50 flex justify-between items-center no-print">
                    <button type="button" onclick="addTransferRow()" class="px-3 py-1 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded text-xs font-bold transition">
                        {{ t('+ إضافة مادة للمناقلة') }}
                    </button>
                    <span class="text-xs text-gray-500 font-mono">{{ t('عدد البنود المنقولة:') }} <span id="transferCount" class="font-bold text-gray-800">1</span></span>
                </div>
            </div>

            <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm space-y-2">
                <label class="block font-bold text-gray-700">{{ t('بيان وأسباب المناقلة:') }}</label>
                <textarea name="notes" rows="2" placeholder="{{ t('ملاحظات إضافية...') }}" class="w-full bg-gray-50 border border-gray-300 rounded-lg p-2 text-xs">{{ old('notes') }}</textarea>
            </div>
        </div>
    </form>

    @if(isset($recentTransfers) && $recentTransfers->isNotEmpty())
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden no-print">
            <div class="px-4 py-2.5 border-b bg-gray-50 font-black text-[#1F2E4A]">{{ t('أحدث سندات المناقلة الداخلية') }}</div>
            <div class="overflow-x-auto">
                <table class="w-full text-start text-xs">
                    <thead class="bg-gray-100 text-gray-700 font-bold">
                        <tr>
                            <th class="py-2 px-3">{{ t('رقم السند') }}</th>
                            <th class="py-2 px-3">{{ t('التاريخ') }}</th>
                            <th class="py-2 px-3">{{ t('من مخزن') }}</th>
                            <th class="py-2 px-3">{{ t('إلى مخزن') }}</th>
                            <th class="py-2 px-3">{{ t('سائق النقل') }}</th>
                            <th class="py-2 px-3">{{ t('ملاحظات') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($recentTransfers as $tr)
                            <tr class="hover:bg-gray-50">
                                <td class="py-2 px-3 font-mono font-bold text-[#1F2E4A]">{{ $tr->transfer_no }}</td>
                                <td class="py-2 px-3 font-mono">{{ $tr->transfer_date }}</td>
                                <td class="py-2 px-3">{{ $tr->from_warehouse }}</td>
                                <td class="py-2 px-3">{{ $tr->to_warehouse }}</td>
                                <td class="py-2 px-3">{{ $tr->driver_name ?? '—' }}</td>
                                <td class="py-2 px-3 text-gray-600">{{ $tr->notes ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

</div>

<script>
    const transferProductsList = @json($productsPayload);
    const trfSelectPlaceholder = @json(t('— اختر الصنف من المستودع —'));
    const trfAvailLabel = @json(t('متاح:'));
    let nextTransferRowIdx = 1;

    function escTrf(s) {
        return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function buildProductOptionsHtml() {
        let html = `<option value="">${escTrf(trfSelectPlaceholder)}</option>`;
        transferProductsList.forEach(p => {
            const qtyStr = Number(p.qty || 0).toFixed(3).replace(/\.?0+$/, '') || '0';
            html += `<option value="${p.id}" data-code="${escTrf(p.code)}" data-name="${escTrf(p.name)}" data-unit="${escTrf(p.unit)}" data-qty="${p.qty}">${escTrf(p.code)} — ${escTrf(p.name)} (${escTrf(trfAvailLabel)} ${qtyStr})</option>`;
        });
        return html;
    }

    function onTransferProductSelect(idx, sel) {
        const opt = sel.options[sel.selectedIndex];
        const codeEl = document.getElementById('trf_code_' + idx);
        const nameEl = document.getElementById('trf_name_' + idx);
        const unitEl = document.getElementById('trf_unit_' + idx);
        if (!opt || !opt.value) {
            if (codeEl) codeEl.value = '';
            if (nameEl) nameEl.value = '';
            return;
        }
        if (codeEl) codeEl.value = opt.getAttribute('data-code') || '';
        if (nameEl) nameEl.value = opt.getAttribute('data-name') || '';
        if (unitEl) {
            const u = opt.getAttribute('data-unit') || @json(t('قطعة'));
            let matched = false;
            Array.from(unitEl.options).forEach(o => {
                if (o.value === u) { o.selected = true; matched = true; }
            });
            if (!matched) {
                const newOpt = document.createElement('option');
                newOpt.value = u;
                newOpt.textContent = u;
                newOpt.selected = true;
                unitEl.appendChild(newOpt);
            }
        }
    }

    function renumberTransferRows() {
        const rows = document.querySelectorAll('#transferRows tr');
        rows.forEach((tr, i) => {
            const seq = tr.querySelector('.row-seq');
            if (seq) seq.textContent = String(i + 1);
        });
        document.getElementById('transferCount').innerText = String(rows.length);
    }

    function addTransferRow() {
        const tbody = document.getElementById('transferRows');
        const idx = nextTransferRowIdx++;
        const newRow = document.createElement('tr');
        newRow.className = "hover:bg-gray-50/80 transition";
        newRow.id = "trf_row_" + idx;
        newRow.innerHTML = `
            <td class="py-1.5 px-2 text-center font-mono text-gray-400 row-seq"></td>
            <td class="py-1.5 px-2">
                <select name="items[${idx}][product_id]" onchange="onTransferProductSelect(${idx}, this)" required class="w-full min-w-0 bg-white border border-gray-300 rounded px-2 py-1 font-bold text-gray-800">
                    ${buildProductOptionsHtml()}
                </select>
                <input type="hidden" name="items[${idx}][name]" id="trf_name_${idx}" value="">
            </td>
            <td class="py-1.5 px-2">
                <input type="text" name="items[${idx}][code]" id="trf_code_${idx}" placeholder="${escTrf(@json(t('رقم المادة')))}" class="w-full bg-gray-50 border border-gray-300 rounded px-1.5 py-1 font-mono text-[11px]">
            </td>
            <td class="py-1.5 px-2">
                <select name="items[${idx}][unit]" id="trf_unit_${idx}" class="w-full bg-white border border-gray-300 rounded px-1.5 py-1 text-[11px]">
                    <option value="قطعة">${escTrf(@json(t('قطعة')))}</option>
                    <option value="صندوق">${escTrf(@json(t('صندوق')))}</option>
                    <option value="كيلو">${escTrf(@json(t('كيلو')))}</option>
                    <option value="متر">${escTrf(@json(t('متر')))}</option>
                </select>
            </td>
            <td class="py-1.5 px-2">
                <input type="number" step="0.001" name="items[${idx}][qty]" value="1" min="0.001" required class="w-full bg-white border border-gray-300 rounded px-1.5 py-1 text-center font-mono font-bold">
            </td>
            <td class="py-1.5 px-2">
                <input type="date" name="items[${idx}][expiry_date]" value="" class="w-full bg-white border border-gray-300 rounded px-1 py-1 font-mono text-[10px]">
            </td>
            <td class="py-1.5 px-2">
                <input type="text" name="items[${idx}][notes]" placeholder="${escTrf(@json(t('ملاحظات...')))}" class="w-full bg-white border border-gray-300 rounded px-2 py-1 text-[11px]">
            </td>
            <td class="py-1.5 px-2 text-center no-print">
                <button type="button" onclick="removeTransferRow(${idx})" class="text-rose-600 hover:text-rose-800 font-bold px-1.5 py-0.5 rounded text-sm">&times;</button>
            </td>
        `;
        tbody.appendChild(newRow);
        renumberTransferRows();
    }

    function removeTransferRow(idx) {
        const rows = document.querySelectorAll('#transferRows tr');
        if (rows.length > 1) {
            const row = document.getElementById('trf_row_' + idx);
            if (row) row.remove();
            renumberTransferRows();
        } else {
            alert(@json(t('يجب الإبقاء على مادة واحدة على الأقل في الإرسالية.')));
        }
    }
</script>
@endsection
