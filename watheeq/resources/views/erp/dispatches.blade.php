@extends('layouts.app')

@section('title', t('الإرساليات ومناقلات المخزون | وثيق ERP'))

@section('content')
@php
    $isEn = app()->getLocale() === 'en';
    $dirArrow = $isEn ? '&rarr;' : '&larr;';
    $defaultWh = ($warehouses[0] ?? null) ?: t('المستودع الرئيسي');
    $tenantDisplay = ($isEn && !empty($tenant->name_en)) ? $tenant->name_en : ($tenant->name ?? t('وثيق ERP'));
@endphp
<div class="space-y-6 min-w-0 max-w-full" dir="{{ $isEn ? 'ltr' : 'rtl' }}">

    <!-- Header & Action Bar -->
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-4 no-print">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A] border border-[#1F2E4A]/20">{{ t('المخازن واللوجستيات') }}</span>
                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A] border border-[#1F2E4A]/20">{{ t('الإرساليات ومناقلات الفروع') }}</span>
            </div>
            <h1 class="text-xl font-black text-gray-900 mt-1">{{ t('إرساليات البضاعة، التحويل بين المستودعات والطلبيات') }}</h1>
            <p class="text-xs text-gray-500">{{ t('توثيق خروج ودخول البضائع، بيانات السائقين والمركبات، والمناقلة بين الفروع') }}</p>
        </div>
        <div class="flex flex-wrap gap-2 w-full md:w-auto">
            <button type="button" onclick="document.getElementById('newDispatchModal').classList.remove('hidden')" class="px-4 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-xl text-xs font-bold transition shadow-sm whitespace-nowrap">
                {{ t('+ إصدار إرسالية جديدة') }}
            </button>
            <button type="button" onclick="watheeqPrint('printableA4Area', 'a4')" class="px-4 py-2 border border-gray-300 hover:bg-gray-50 text-gray-700 rounded-xl text-xs font-bold transition whitespace-nowrap inline-flex items-center gap-1">
                <i class="bi bi-printer"></i> {{ t('طباعة السجل (A4)') }}
            </button>
        </div>
    </div>

    <!-- Quick Stats -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <div class="text-xs text-gray-500 font-semibold mb-1">{{ t('إرساليات مبيعات صادرة للعملاء') }}</div>
            <div class="text-2xl font-black text-[#1F2E4A]">{{ $totalDeliveries }} <span class="text-xs font-normal text-gray-600">{{ t('إرسالية') }}</span></div>
            <div class="text-[11px] text-gray-400 mt-1">{{ t('خرجت من المستودعات وسلمت للزبائن') }}</div>
        </div>

        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <div class="text-xs text-gray-500 font-semibold mb-1">{{ t('إرساليات استلام وتوريد بضائع') }}</div>
            <div class="text-2xl font-black text-emerald-700">{{ $totalReceipts }} <span class="text-xs font-normal text-gray-600">{{ t('شحنة واردة') }}</span></div>
            <div class="text-[11px] text-gray-400 mt-1">{{ t('تم إدخالها وتفريغها في المستودع') }}</div>
        </div>

        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <div class="text-xs text-gray-500 font-semibold mb-1">{{ t('مناقلات وشحنات قيد النقل والتوصيل') }}</div>
            <div class="text-2xl font-black text-amber-600">{{ $inTransit }} <span class="text-xs font-normal text-gray-600">{{ t('على الطريق') }}</span></div>
            <div class="text-[11px] text-gray-400 mt-1">{{ t('بين مستودعات الفروع والمشاريع') }}</div>
        </div>
    </div>

    <!-- Dispatches Table / Printable A4 Area -->
    <div id="printableA4Area" class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="p-4 border-b border-gray-200 bg-gray-50/70 flex justify-between items-center">
            <h2 class="text-sm font-black text-gray-800">{{ t('سجل الإرساليات ومناقلات المخزون') }}</h2>
            <span class="text-xs text-gray-500 font-mono">{{ t('العدد:') }} {{ count($dispatches) }}</span>
        </div>

        <div class="overflow-x-auto w-full max-w-full">
            <table class="w-full text-start text-xs">
                <thead>
                    <tr class="bg-gray-100/80 text-gray-600 border-b border-gray-200 font-bold">
                        <th class="py-3 px-4 whitespace-nowrap">{{ t('رقم الإرسالية') }}</th>
                        <th class="py-3 px-4 whitespace-nowrap">{{ t('النوع') }}</th>
                        <th class="py-3 px-4 whitespace-nowrap">{{ t('الطرف الثاني / الوجهة') }}</th>
                        <th class="py-3 px-4 whitespace-nowrap">{{ t('التاريخ') }}</th>
                        <th class="py-3 px-4 whitespace-nowrap">{{ t('السائق والمركبة') }}</th>
                        <th class="py-3 px-4 whitespace-nowrap">{{ t('المستودع المصدر') }} {!! $dirArrow !!} {{ t('الهدف') }}</th>
                        <th class="py-3 px-4 text-center whitespace-nowrap">{{ t('الكمية') }}</th>
                        <th class="py-3 px-4 text-center whitespace-nowrap">{{ t('الحالة') }}</th>
                        <th class="py-3 px-4 text-center whitespace-nowrap no-print">{{ t('بوليصة A4') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($dispatches as $dsp)
                        @php
                            $typeLabel = match ($dsp->type) {
                                'delivery_out' => t('إرسالية مبيعات'),
                                'receipt_in' => t('إرسالية استلام'),
                                'branch_transfer' => t('مناقلة فروع'),
                                default => t('طلبية'),
                            };
                            $statusLabel = match ($dsp->status) {
                                'delivered' => t('تم التسليم'),
                                'in_transit' => t('قيد النقل'),
                                'received' => t('مستلمة بالمستودع'),
                                default => $dsp->status,
                            };
                            $waybillPayload = [
                                'dispatch_no' => $dsp->dispatch_no,
                                'type_label' => $typeLabel,
                                'party_name' => $dsp->party_name,
                                'date' => $dsp->date,
                                'driver_name' => $dsp->driver_name ?: '—',
                                'vehicle_no' => $dsp->vehicle_no ?: '—',
                                'source_warehouse' => $dsp->source_warehouse,
                                'dest_warehouse' => $dsp->dest_warehouse ?: t('العميل'),
                                'total_qty' => number_format((float) $dsp->total_qty, 3),
                                'status_label' => $statusLabel,
                                'notes' => $dsp->notes ?: '—',
                            ];
                        @endphp
                        <tr class="hover:bg-gray-50/80 transition">
                            <td class="py-3 px-4 font-mono font-bold text-[#1F2E4A]">{{ $dsp->dispatch_no }}</td>
                            <td class="py-3 px-4">
                                @if($dsp->type === 'delivery_out')
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-blue-100 text-blue-800">{{ $typeLabel }}</span>
                                @elseif($dsp->type === 'receipt_in')
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800">{{ $typeLabel }}</span>
                                @elseif($dsp->type === 'branch_transfer')
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-purple-100 text-purple-800">{{ $typeLabel }}</span>
                                @else
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-gray-100 text-gray-800">{{ $typeLabel }}</span>
                                @endif
                            </td>
                            <td class="py-3 px-4 font-bold text-gray-900">{{ $dsp->party_name }}</td>
                            <td class="py-3 px-4 font-mono text-gray-600">{{ $dsp->date }}</td>
                            <td class="py-3 px-4 text-gray-700">
                                {{ $dsp->driver_name ?? '-' }} <span class="text-[10px] text-gray-400 font-mono">({{ $dsp->vehicle_no ?? t('بدون مركبة') }})</span>
                            </td>
                            <td class="py-3 px-4 text-gray-600 text-[11px]">
                                {{ $dsp->source_warehouse }} {!! $dirArrow !!} {{ $dsp->dest_warehouse ?? t('العميل') }}
                            </td>
                            <td class="py-3 px-4 text-center font-mono font-bold text-gray-900">{{ number_format((float) $dsp->total_qty, 3) }}</td>
                            <td class="py-3 px-4 text-center">
                                @if($dsp->status === 'delivered')
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800">{{ $statusLabel }}</span>
                                @elseif($dsp->status === 'in_transit')
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800">{{ $statusLabel }}</span>
                                @elseif($dsp->status === 'received')
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-teal-100 text-teal-800">{{ $statusLabel }}</span>
                                @else
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-gray-100 text-gray-800">{{ $statusLabel }}</span>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-center no-print">
                                <button type="button" data-waybill='@json($waybillPayload)' onclick="openWaybillPrintModal(this)" class="px-2.5 py-1 bg-[#1F2E4A]/10 hover:bg-[#1F2E4A] text-[#1F2E4A] hover:text-white rounded-lg text-[10px] font-bold transition inline-flex items-center gap-1">
                                    <i class="bi bi-printer"></i> {{ t('بوليصة A4') }}
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="py-8 text-center text-gray-400">{{ t('لا توجد إرساليات مسجلة حالياً.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>

<!-- Modal: Individual Dispatch A4 Waybill Print (QA-082) -->
<div id="waybillModal" class="hidden fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4 overflow-y-auto no-print">
    <div class="bg-white rounded-2xl max-w-2xl w-full p-6 shadow-2xl space-y-4 my-8" dir="{{ $isEn ? 'ltr' : 'rtl' }}">
        <div class="flex justify-between items-center border-b pb-2.5">
            <h3 class="text-sm font-black text-[#1F2E4A]">{{ t('بوليصة إرسالية ونقل بضاعة (Waybill A4)') }}</h3>
            <button type="button" onclick="document.getElementById('waybillModal').classList.add('hidden')" class="text-gray-400 hover:text-gray-700 text-xl font-bold">&times;</button>
        </div>

        <div id="printableWaybillArea" class="p-4 border border-gray-200 rounded-xl bg-white space-y-4 text-xs">
            <div class="flex justify-between items-start border-b-2 border-[#1F2E4A] pb-3">
                <div>
                    <div class="text-base font-black text-[#1F2E4A]">{{ $tenantDisplay }}</div>
                    <div class="text-[11px] text-gray-500">{{ $tenant->address ?? '' }}</div>
                </div>
                <div class="text-end">
                    <div class="text-sm font-black text-[#1F2E4A]">{{ t('بوليصة إرسالية بضاعة') }}</div>
                    <div id="wbNo" class="font-mono font-bold text-gray-800"></div>
                    <div id="wbDate" class="font-mono text-[11px] text-gray-500"></div>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3 bg-gray-50 p-3 rounded-lg border">
                <div><span class="text-gray-500">{{ t('نوع الإرسالية:') }}</span> <strong id="wbType" class="text-gray-900"></strong></div>
                <div><span class="text-gray-500">{{ t('الطرف الثاني / المستلم:') }}</span> <strong id="wbParty" class="text-gray-900"></strong></div>
                <div><span class="text-gray-500">{{ t('المستودع المصدر:') }}</span> <strong id="wbSource" class="text-gray-900"></strong></div>
                <div><span class="text-gray-500">{{ t('المستودع الهدف / الوجهة:') }}</span> <strong id="wbDest" class="text-gray-900"></strong></div>
                <div><span class="text-gray-500">{{ t('اسم السائق:') }}</span> <strong id="wbDriver" class="text-gray-900"></strong></div>
                <div><span class="text-gray-500">{{ t('رقم المركبة:') }}</span> <strong id="wbVehicle" class="font-mono text-gray-900"></strong></div>
            </div>

            <div class="border rounded-lg overflow-hidden">
                <table class="w-full text-start text-xs">
                    <thead class="bg-[#1F2E4A] text-white font-bold">
                        <tr>
                            <th class="py-2 px-3">{{ t('رقم الإرسالية') }}</th>
                            <th class="py-2 px-3 text-center">{{ t('إجمالي الكمية / الطرود') }}</th>
                            <th class="py-2 px-3 text-center">{{ t('الحالة') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td id="wbTableNo" class="py-2.5 px-3 font-mono font-bold"></td>
                            <td id="wbQty" class="py-2.5 px-3 text-center font-mono font-black text-sm"></td>
                            <td id="wbStatus" class="py-2.5 px-3 text-center font-bold"></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="text-[11px] text-gray-700"><span class="font-bold">{{ t('ملاحظات:') }}</span> <span id="wbNotes"></span></div>

            <div class="grid grid-cols-3 gap-4 pt-6 border-t border-dashed text-center text-[11px] font-bold text-gray-600">
                <div><div class="border-b border-gray-400 h-8 mb-1"></div>{{ t('توقيع أمين المستودع') }}</div>
                <div><div class="border-b border-gray-400 h-8 mb-1"></div>{{ t('توقيع السائق / الناقل') }}</div>
                <div><div class="border-b border-gray-400 h-8 mb-1"></div>{{ t('توقيع المستلم') }}</div>
            </div>
        </div>

        <div class="flex justify-end gap-2 pt-2 border-t">
            <button type="button" onclick="watheeqPrint('printableWaybillArea', 'a4')" class="px-5 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-xl text-xs font-bold inline-flex items-center gap-1.5">
                <i class="bi bi-printer"></i> {{ t('طباعة البوليصة (A4)') }}
            </button>
            <button type="button" onclick="document.getElementById('waybillModal').classList.add('hidden')" class="px-4 py-2 border rounded-xl text-xs font-bold">{{ t('إغلاق') }}</button>
        </div>
    </div>
</div>

<!-- Modal: New Dispatch -->
<div id="newDispatchModal" class="hidden fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4 overflow-y-auto no-print">
    <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-gray-200 my-8" dir="{{ $isEn ? 'ltr' : 'rtl' }}">
        <div class="flex justify-between items-center border-b pb-3 mb-4">
            <h3 class="text-base font-black text-gray-800">{{ t('إصدار بوليصة إرسالية جديدة') }}</h3>
            <button type="button" onclick="document.getElementById('newDispatchModal').classList.add('hidden')" class="text-gray-400 hover:text-gray-600 font-bold text-sm">{{ t('إغلاق [x]') }}</button>
        </div>

        <form method="POST" action="{{ route('erp.dispatches.store') }}" class="space-y-3 text-xs">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('نوع الإرسالية') }}</label>
                    <select name="type" class="w-full border rounded-lg p-2 font-bold">
                        <option value="delivery_out">{{ t('إرسالية مبيعات صادرة') }}</option>
                        <option value="receipt_in">{{ t('إرسالية استلام واردة') }}</option>
                        <option value="branch_transfer">{{ t('مناقلة داخلية بين الفروع') }}</option>
                        <option value="sales_order">{{ t('طلبية مبيعات') }}</option>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('تاريخ الإرسالية') }}</label>
                    <input type="date" name="date" value="{{ old('date', date('Y-m-d')) }}" required class="w-full border rounded-lg p-2 font-mono">
                </div>
            </div>

            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('اسم الطرف الثاني / العميل أو المورد') }}</label>
                <input type="text" name="party_name" value="{{ old('party_name') }}" required placeholder="{{ t('مثال: مؤسسة القدس للمقاولات') }}" class="w-full border rounded-lg p-2">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('المستودع المصدر') }}</label>
                    <input type="text" name="source_warehouse" value="{{ old('source_warehouse', $defaultWh) }}" required class="w-full border rounded-lg p-2">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('المستودع الهدف / الوجهة') }}</label>
                    <input type="text" name="dest_warehouse" value="{{ old('dest_warehouse') }}" placeholder="{{ t('موقع العميل أو مستودع الفرع') }}" class="w-full border rounded-lg p-2">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('اسم السائق') }}</label>
                    <input type="text" name="driver_name" value="{{ old('driver_name') }}" placeholder="{{ t('مثال: أحمد الشوبكي') }}" class="w-full border rounded-lg p-2">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('رقم لوحة المركبة') }}</label>
                    <input type="text" name="vehicle_no" value="{{ old('vehicle_no') }}" placeholder="{{ t('مثال: شحن 12-9844') }}" class="w-full border rounded-lg p-2 font-mono">
                </div>
            </div>

            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('إجمالي عدد الطرود / الكمية') }}</label>
                <input type="number" step="0.001" min="0.001" name="total_qty" value="{{ old('total_qty', '1.000') }}" required class="w-full border rounded-lg p-2 font-mono font-bold">
            </div>

            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('ملاحظات الإرسالية وموقع التفريغ') }}</label>
                <textarea name="notes" rows="2" placeholder="{{ t('ملاحظات إضافية...') }}" class="w-full border rounded-lg p-2">{{ old('notes') }}</textarea>
            </div>

            <div class="pt-3 border-t flex justify-end gap-2">
                <button type="button" onclick="document.getElementById('newDispatchModal').classList.add('hidden')" class="px-4 py-2 border rounded-xl font-bold">{{ t('إلغاء') }}</button>
                <button type="submit" class="px-5 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-xl font-bold">{{ t('إصدار الإرسالية') }}</button>
            </div>
        </form>
    </div>
</div>

<script>
    function openWaybillPrintModal(btn) {
        const d = JSON.parse(btn.getAttribute('data-waybill') || '{}');
        document.getElementById('wbNo').textContent = d.dispatch_no || '';
        document.getElementById('wbTableNo').textContent = d.dispatch_no || '';
        document.getElementById('wbDate').textContent = d.date || '';
        document.getElementById('wbType').textContent = d.type_label || '';
        document.getElementById('wbParty').textContent = d.party_name || '';
        document.getElementById('wbSource').textContent = d.source_warehouse || '';
        document.getElementById('wbDest').textContent = d.dest_warehouse || '';
        document.getElementById('wbDriver').textContent = d.driver_name || '—';
        document.getElementById('wbVehicle').textContent = d.vehicle_no || '—';
        document.getElementById('wbQty').textContent = d.total_qty || '0.000';
        document.getElementById('wbStatus').textContent = d.status_label || '';
        document.getElementById('wbNotes').textContent = d.notes || '—';
        document.getElementById('waybillModal').classList.remove('hidden');
    }
</script>
@endsection
