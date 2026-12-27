@extends('layouts.app')

@section('title', t('كشف حركات الأصناف والمخزون | وثيق ERP'))

@section('content')
<div class="space-y-4 font-sans text-xs" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
    @include('erp.partials.print_report_header', [
        'reportTitle' => t('كشف حركات الأصناف والمستودعات'),
        'dateFrom' => $from ?? date('Y-01-01'),
        'dateTo' => $to ?? date('Y-m-d'),
    ])

    <!-- Top Ribbon -->
    <div class="bg-white p-3 rounded-xl border border-gray-200 shadow-sm flex flex-wrap items-center justify-between gap-2 no-print">
        <div class="flex items-center gap-2">
            <span class="text-sm font-black text-gray-800">{{ t('كشف حركات الأصناف والمستودعات (Stock Item Ledger)') }}</span>
            <span class="bg-[#1F2E4A] text-white text-[11px] px-2 py-0.5 rounded font-black">{{ t('المخزون والمستودعات') }}</span>
        </div>
        <div class="flex items-center gap-1.5 flex-wrap">
            <button type="button" onclick="window.print()" class="px-4 py-1.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded font-bold shadow-sm transition">
                {{ t('طباعة الكشف (A4)') }}
            </button>
            <a href="{{ route('erp.products') }}" class="px-3.5 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                {{ t('سجل الأصناف') }}
            </a>
            <a href="{{ route('erp.reports') }}" class="px-3.5 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                {{ t('شجرة التقارير') }}
            </a>
        </div>
    </div>

    <!-- Real GET Filter Form -->
    <form method="GET" action="{{ route('erp.reports.stock_ledger') }}" class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm space-y-3 no-print">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <div>
                <label class="block text-gray-600 font-bold mb-1">{{ t('الصنف أو الباركود:') }}</label>
                <select name="product_id" class="w-full border rounded px-2 py-1.5 font-bold bg-slate-50">
                    <option value="">{{ t('-- جميع الأصناف والمخزون --') }}</option>
                    @foreach($products as $p)
                        <option value="{{ $p->id }}" {{ (string) ($productId ?? '') === (string) $p->id ? 'selected' : '' }}>
                            {{ $p->code }} - {{ $p->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-gray-600 font-bold mb-1">{{ t('المستودع / المخزن:') }}</label>
                <select name="warehouse" class="w-full border rounded px-2 py-1.5">
                    <option value="all">{{ t('كافة المستودعات والفروع') }}</option>
                    @foreach($warehouses ?? [] as $wh)
                        <option value="{{ $wh }}" {{ ($warehouse ?? 'all') === $wh ? 'selected' : '' }}>{{ $wh }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-gray-600 font-bold mb-1">{{ t('نوع الحركة:') }}</label>
                <select name="movement_type" class="w-full border rounded px-2 py-1.5 font-bold">
                    <option value="all" {{ ($moveType ?? 'all') === 'all' ? 'selected' : '' }}>{{ t('كافة الحركات') }}</option>
                    <option value="opening" {{ ($moveType ?? '') === 'opening' ? 'selected' : '' }}>{{ t('رصيد افتتاحي') }}</option>
                    <option value="purchase" {{ ($moveType ?? '') === 'purchase' ? 'selected' : '' }}>{{ t('فواتير مشتريات') }}</option>
                    <option value="sale" {{ ($moveType ?? '') === 'sale' ? 'selected' : '' }}>{{ t('فواتير مبيعات') }}</option>
                    <option value="transfer" {{ ($moveType ?? '') === 'transfer' ? 'selected' : '' }}>{{ t('تحويلات مستودعية') }}</option>
                    <option value="stocktake" {{ ($moveType ?? '') === 'stocktake' ? 'selected' : '' }}>{{ t('مطابقة جرد فعلي') }}</option>
                    <option value="adjustment" {{ ($moveType ?? '') === 'adjustment' ? 'selected' : '' }}>{{ t('تسويات مخزون') }}</option>
                </select>
            </div>
            <div>
                <label class="block text-gray-600 font-bold mb-1">{{ t('الفترة الزمنية:') }}</label>
                <div class="flex gap-1">
                    <input type="date" name="from" value="{{ $from ?? date('Y-01-01') }}" class="w-1/2 border rounded px-1.5 py-1.5">
                    <input type="date" name="to" value="{{ $to ?? date('Y-m-d') }}" class="w-1/2 border rounded px-1.5 py-1.5">
                </div>
            </div>
        </div>

        <div class="pt-2 border-t border-gray-100 flex items-center justify-between">
            <div class="flex items-center gap-4 text-[11px] font-bold">
                <span class="text-gray-600">{{ t('إجمالي الحركات:') }} <strong class="font-mono text-[#1F2E4A]">{{ count($movements ?? []) }}</strong></span>
                <span class="text-emerald-700">{{ t('الوارد (+):') }} <strong class="font-mono">{{ number_format((float) ($totalIn ?? 0), 3) }}</strong></span>
                <span class="text-rose-700">{{ t('المنصرف (-):') }} <strong class="font-mono">{{ number_format((float) ($totalOut ?? 0), 3) }}</strong></span>
            </div>
            <button type="submit" class="px-6 py-1.5 bg-[#1F2E4A] text-white font-bold rounded shadow-sm hover:bg-[#343A40] transition">
                {{ t('تطبيق البحث') }}
            </button>
        </div>
    </form>

    <!-- Real Live Stock Movements Ledger -->
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 space-y-3 overflow-x-auto w-full max-w-full">
        <table class="w-full border-collapse border border-gray-200 text-start text-xs">
            <thead>
                <tr class="bg-[#1F2E4A] text-white">
                    <th class="p-2 border">{{ t('التاريخ') }}</th>
                    <th class="p-2 border">{{ t('نوع الحركة') }}</th>
                    <th class="p-2 border">{{ t('المستودع') }}</th>
                    <th class="p-2 border">{{ t('الصنف') }}</th>
                    <th class="p-2 border text-center">{{ t('الوارد (+)') }}</th>
                    <th class="p-2 border text-center">{{ t('المنصرف (-)') }}</th>
                    <th class="p-2 border text-center">{{ t('تكلفة الوحدة') }}</th>
                    <th class="p-2 border text-center">{{ t('إجمالي التكلفة') }}</th>
                    <th class="p-2 border text-center">{{ t('الرصيد بعد الحركة') }}</th>
                    <th class="p-2 border">{{ t('البيان / المرجع') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 font-mono">
                @php
                    $movementTypeLabels = [
                        'opening' => t('رصيد افتتاحي'),
                        'opening_stock' => t('رصيد افتتاحي'),
                        'purchase' => t('فاتورة مشتريات'),
                        'sale' => t('فاتورة مبيعات'),
                        'pos_sale' => t('مبيعات نقطة البيع (POS)'),
                        'return_sale' => t('مردودات مبيعات'),
                        'sale_return' => t('مردودات مبيعات'),
                        'return_purchase' => t('مردودات مشتريات'),
                        'purchase_return' => t('مردودات مشتريات'),
                        'transfer' => t('تحويل مستودعي'),
                        'transfer_in' => t('تحويل وارد'),
                        'transfer_out' => t('تحويل صادر'),
                        'stocktake' => t('مطابقة جرد فعلي'),
                        'adjustment' => t('تسوية مخزون'),
                        'stock_adjustment' => t('تسوية مخزون'),
                        'manufacturing_in' => t('إدخال إنتاج تام'),
                        'manufacturing_out' => t('صرف مواد خام للتصنيع'),
                        'reversal' => t('عكس حركة مخزنية'),
                        'invoice_reversal' => t('عكس فاتورة'),
                    ];
                @endphp
                @forelse($movements ?? [] as $m)
                    @php
                        $qty = (float) ($m->quantity ?? 0);
                        $inQty = $qty > 0 ? $qty : 0;
                        $outQty = $qty < 0 ? abs($qty) : 0;
                        $rawMoveType = strtolower(trim((string) ($m->movement_type ?? '')));
                        $moveLabel = $movementTypeLabels[$rawMoveType] ?? t((string) ($m->movement_type ?? '-'));
                    @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="p-2 border font-mono whitespace-nowrap"><span class="bidi-ltr">{{ $m->movement_date }}</span></td>
                        <td class="p-2 border font-sans font-bold {{ $inQty > 0 ? 'text-emerald-700' : 'text-rose-700' }}">
                            {{ $moveLabel }}
                        </td>
                        <td class="p-2 border font-sans">{{ $m->warehouse ?? '-' }}</td>
                        <td class="p-2 border font-sans font-bold">
                            <span class="font-mono text-[10px] text-slate-600 bidi-ltr">{{ $m->product_code ?? '' }}</span>
                            {{ $m->product_name ?? ('#' . $m->product_id) }}
                        </td>
                        <td class="p-2 border text-center {{ $inQty > 0 ? 'text-emerald-700 font-bold' : 'text-slate-400' }}">
                            <span class="bidi-ltr">{{ $inQty > 0 ? number_format($inQty, 3) : '0' }}</span>
                        </td>
                        <td class="p-2 border text-center {{ $outQty > 0 ? 'text-rose-700 font-bold' : 'text-slate-400' }}">
                            <span class="bidi-ltr">{{ $outQty > 0 ? number_format($outQty, 3) : '0' }}</span>
                        </td>
                        <td class="p-2 border text-center"><span class="bidi-ltr">{{ number_format((float) ($m->unit_cost ?? 0), 3) }}</span></td>
                        <td class="p-2 border text-center font-bold"><span class="bidi-ltr">{{ number_format((float) ($m->total_cost ?? 0), 3) }}</span></td>
                        <td class="p-2 border text-center font-black text-[#1F2E4A]"><span class="bidi-ltr">{{ number_format((float) ($m->balance_after ?? 0), 3) }}</span></td>
                        <td class="p-2 border font-sans text-slate-600">{{ $m->notes ?? '-' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="10" class="p-6 text-center text-slate-500 font-sans font-bold">
                            {{ t('لا توجد حركات مخزنية مسجلة ضمن معايير البحث المحددة.') }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
