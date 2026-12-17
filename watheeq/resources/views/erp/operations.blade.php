@extends('layouts.app')

@section('title', t('مركز العمليات التشغيلية | وثيق ERP'))

@section('content')
@php
    $isEn = app()->getLocale() === 'en';
    $currency = $tenant->currency ?? 'JOD';
    $companyDisplayName = ($isEn && !empty($tenant->name_en)) ? $tenant->name_en : ($tenant->name ?? t('وثيق لإدارة الأعمال'));
    $productMap = $products->keyBy('id');
    $projectMap = $projects->keyBy('id');
    $woStatusLabels = [
        'planned' => t('مخطط'),
        'in_progress' => t('قيد التنفيذ'),
        'completed' => t('مكتمل'),
    ];
@endphp
<div class="space-y-6" dir="{{ $isEn ? 'ltr' : 'rtl' }}">
    <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
        <h2 class="text-xl font-bold text-[#1F2E4A]">{{ t('مركز العمليات التشغيلية') }}</h2>
        <p class="text-xs text-gray-500">{{ t('الدوام والاستيراد الحيوي، استبعاد الأصول، أوامر الإنتاج، المستخلصات، إعادة التزويد، وطابور البيع دون اتصال') }}</p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- FR-C1 -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 space-y-3">
            <h3 class="font-bold text-sm text-[#1F2E4A]">{{ t('ورديات الدوام واحتساب الساعات') }}</h3>
            <div class="overflow-x-auto">
                <table class="w-full text-start text-xs">
                    <thead class="bg-gray-100">
                        <tr>
                            <th class="py-1.5 px-2 text-start">{{ t('الوردية') }}</th>
                            <th class="py-1.5 px-2 text-start">{{ t('من') }}</th>
                            <th class="py-1.5 px-2 text-start">{{ t('إلى') }}</th>
                            <th class="py-1.5 px-2 text-start">{{ t('سماحية') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($shifts as $shift)
                        <tr class="border-b">
                            <td class="py-1.5 px-2 font-bold">{{ $shift->name }}</td>
                            <td class="py-1.5 px-2 font-mono">{{ $shift->start_time }}</td>
                            <td class="py-1.5 px-2 font-mono">{{ $shift->end_time }}</td>
                            <td class="py-1.5 px-2 font-mono">{{ $shift->grace_minutes }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="4" class="py-4 text-center text-gray-400">{{ t('لا توجد ورديات') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <form action="{{ route('erp.operations.shifts.store') }}" method="POST" class="grid grid-cols-2 gap-2 text-xs">
                @csrf
                <input type="text" name="name" required placeholder="{{ t('اسم الوردية') }}" class="col-span-2 p-2 border rounded-lg bg-gray-50 min-w-0">
                <input type="time" name="start_time" required class="p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                <input type="time" name="end_time" required class="p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                <input type="number" name="grace_minutes" value="15" class="p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                <label class="flex items-center gap-2 text-[11px] font-semibold">
                    <input type="checkbox" name="crosses_midnight" value="1"> {{ t('يعبر منتصف الليل') }}
                </label>
                <button type="submit" class="col-span-2 py-2 bg-[#1F2E4A] text-white font-bold rounded-lg">{{ t('حفظ الوردية') }}</button>
            </form>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2 border-t">
                <form action="{{ route('erp.operations.shift_minutes') }}" method="POST" class="space-y-2 text-xs">
                    @csrf
                    <input type="text" name="in_time" required placeholder="{{ t('دخول 2026-06-01 22:00') }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono">
                    <input type="text" name="out_time" required placeholder="{{ t('خروج 2026-06-01 06:00') }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono">
                    <button type="submit" class="w-full py-1.5 bg-gray-800 text-white font-bold rounded">{{ t('احتساب الدقائق') }}</button>
                </form>
                <form action="{{ route('erp.operations.attendance.import') }}" method="POST" enctype="multipart/form-data" class="space-y-2 text-xs">
                    @csrf
                    <input type="text" name="device_name" required placeholder="{{ t('اسم جهاز البصمة') }}" class="w-full p-2 border rounded-lg bg-gray-50">
                    <input type="file" name="file" required accept=".csv,.txt" class="w-full p-1.5 border rounded-lg bg-gray-50 text-[10px]">
                    <div class="text-[10px] text-gray-500 leading-relaxed">
                        {{ t('التنسيق المدعوم:') }}
                        <span class="font-mono">employee_code,in_time,out_time</span>
                        {{ t('أو') }}
                        <span class="font-mono">employee_code,punch_at,direction</span>
                    </div>
                    <button type="submit" class="w-full py-1.5 bg-[#1F2E4A] text-white font-bold rounded">{{ t('استيراد البصمات') }}</button>
                </form>
            </div>
            @if($imports->isNotEmpty())
                <div class="text-[11px] text-gray-500">
                    {{ t('آخر استيراد:') }} {{ $imports->first()->device_name }} — {{ $imports->first()->rows_imported }} / {{ $imports->first()->rows_read }}
                </div>
            @endif
        </div>

        <!-- FR-C2 -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 space-y-3">
            <h3 class="font-bold text-sm text-[#1F2E4A]">{{ t('استبعاد الأصول الثابتة') }}</h3>
            <div class="overflow-x-auto">
                <table class="w-full text-start text-xs">
                    <thead class="bg-gray-100">
                        <tr>
                            <th class="py-1.5 px-2 text-start">{{ t('الأصل') }}</th>
                            <th class="py-1.5 px-2 text-start">{{ t('الصافي الدفتري') }}</th>
                            <th class="py-1.5 px-2 text-start">{{ t('الربح/الخسارة') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($disposals as $disposal)
                        <tr class="border-b">
                            <td class="py-1.5 px-2 font-mono">#{{ $disposal->asset_id }}</td>
                            <td class="py-1.5 px-2 font-mono">{{ number_format($disposal->net_book_value, 3) }}</td>
                            <td class="py-1.5 px-2 font-mono {{ $disposal->gain_loss < 0 ? 'text-rose-700' : 'text-emerald-700' }}">{{ number_format($disposal->gain_loss, 3) }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="3" class="py-4 text-center text-gray-400">{{ t('لا توجد عمليات استبعاد') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <form action="{{ route('erp.operations.disposals.store') }}" method="POST" class="grid grid-cols-2 gap-2 text-xs">
                @csrf
                <input type="number" name="asset_id" required placeholder="{{ t('رقم الأصل') }}" class="p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                <select name="kind" class="p-2 border rounded-lg bg-gray-50 min-w-0">
                    <option value="sale">{{ t('بيع') }}</option>
                    <option value="scrap">{{ t('تكهين') }}</option>
                    <option value="trade_in">{{ t('استبدال') }}</option>
                </select>
                <input type="date" name="disposal_date" required value="{{ date('Y-m-d') }}" class="p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                <input type="number" step="0.001" name="cost" required placeholder="{{ t('التكلفة') }}" class="p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                <input type="number" step="0.001" name="accumulated_depreciation" required placeholder="{{ t('مجمع الإهلاك') }}" class="p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                <input type="number" step="0.001" name="proceeds" required placeholder="{{ t('العائد') }}" class="p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                <button type="submit" class="col-span-2 py-2 bg-[#1F2E4A] text-white font-bold rounded-lg">{{ t('تسجيل الاستبعاد') }}</button>
            </form>
        </div>

        <!-- FR-C3: Work Orders + A4 watheeqPrint -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 space-y-3">
            <div class="flex flex-wrap justify-between items-center gap-2">
                <h3 class="font-bold text-sm text-[#1F2E4A]">{{ t('أوامر الإنتاج وتحميل التكلفة') }}</h3>
                @if($workOrders->isNotEmpty())
                    <button type="button" onclick="watheeqPrint('printableWorkOrdersListA4', 'a4')" class="px-2.5 py-1 bg-gray-100 hover:bg-gray-200 text-gray-800 rounded text-[11px] font-bold border no-print">
                        {{ t('طباعة (A4)') }}
                    </button>
                @endif
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-start text-xs">
                    <thead class="bg-gray-100">
                        <tr>
                            <th class="py-1.5 px-2 text-start">{{ t('الصنف') }}</th>
                            <th class="py-1.5 px-2 text-start">{{ t('الكمية') }}</th>
                            <th class="py-1.5 px-2 text-start">{{ t('التكلفة') }}</th>
                            <th class="py-1.5 px-2 text-start">{{ t('القيد') }}</th>
                            <th class="py-1.5 px-2 text-center no-print">{{ t('طباعة') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($workOrders as $order)
                        @php
                            $woProductName = $productMap[$order->product_id]->name ?? ('#' . $order->product_id);
                            $woMaterial = number_format((float) $order->material_cost, 3, '.', '');
                            $woLabour = number_format((float) $order->labour_cost, 3, '.', '');
                            $woOverhead = number_format((float) $order->overhead_cost, 3, '.', '');
                            $woTotal = number_format((float) ($order->material_cost + $order->labour_cost + $order->overhead_cost), 3, '.', '');
                            $woQty = number_format((float) $order->qty_completed, 3, '.', '');
                            $woUnit = ((float) $order->qty_completed > 0) ? number_format(((float) ($order->material_cost + $order->labour_cost + $order->overhead_cost)) / (float) $order->qty_completed, 3, '.', '') : '0.000';
                            $woStatus = $woStatusLabels[$order->status ?? 'completed'] ?? ($order->status ?? 'completed');
                        @endphp
                        <tr class="border-b">
                            <td class="py-1.5 px-2 font-semibold">{{ $woProductName }}</td>
                            <td class="py-1.5 px-2 font-mono">{{ $woQty }}</td>
                            <td class="py-1.5 px-2 font-mono">{{ $woTotal }}</td>
                            <td class="py-1.5 px-2 font-mono">{{ $order->journal_entry_id ?? '—' }}</td>
                            <td class="py-1.5 px-2 text-center no-print">
                                <button type="button"
                                    data-wo-id="{{ $order->id }}"
                                    data-wo-product="{{ $woProductName }}"
                                    data-wo-qty="{{ $woQty }}"
                                    data-wo-material="{{ $woMaterial }}"
                                    data-wo-labour="{{ $woLabour }}"
                                    data-wo-overhead="{{ $woOverhead }}"
                                    data-wo-total="{{ $woTotal }}"
                                    data-wo-unit="{{ $woUnit }}"
                                    data-wo-status="{{ $woStatus }}"
                                    data-wo-je="{{ $order->journal_entry_id ?? '—' }}"
                                    onclick="printSingleWorkOrder(this)"
                                    class="px-2 py-0.5 bg-gray-100 hover:bg-gray-200 text-gray-800 rounded text-[11px] font-bold border">
                                    {{ t('طباعة') }}
                                </button>
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="5" class="py-4 text-center text-gray-400">{{ t('لا توجد أوامر إنتاج') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <form action="{{ route('erp.operations.work_orders.store') }}" method="POST" class="grid grid-cols-2 gap-2 text-xs">
                @csrf
                <select name="product_id" required class="col-span-2 p-2 border rounded-lg bg-gray-50 min-w-0">
                    @foreach($products as $product)
                        <option value="{{ $product->id }}">{{ $product->name }}</option>
                    @endforeach
                </select>
                <input type="number" step="0.001" name="qty" required placeholder="{{ t('الكمية') }}" class="p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                <input type="number" step="0.001" name="material_cost" required placeholder="{{ t('المواد') }}" class="p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                <input type="number" step="0.001" name="labour_cost" required placeholder="{{ t('العمالة') }}" class="p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                <input type="number" step="0.001" name="overhead_cost" required placeholder="{{ t('الصناعية') }}" class="p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                <button type="submit" class="col-span-2 py-2 bg-[#1F2E4A] text-white font-bold rounded-lg">{{ t('إقفال أمر الإنتاج') }}</button>
            </form>
        </div>

        <!-- FR-C4 -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 space-y-3">
            <h3 class="font-bold text-sm text-[#1F2E4A]">{{ t('مستخلصات المشاريع والمحتجزات') }}</h3>
            <div class="overflow-x-auto">
                <table class="w-full text-start text-xs">
                    <thead class="bg-gray-100">
                        <tr>
                            <th class="py-1.5 px-2 text-start">{{ t('المشروع') }}</th>
                            <th class="py-1.5 px-2 text-start">{{ t('الفترة') }}</th>
                            <th class="py-1.5 px-2 text-start">{{ t('الصافي') }}</th>
                            <th class="py-1.5 px-2 text-start">{{ t('المحتجز') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($progressBillings as $billing)
                        <tr class="border-b">
                            <td class="py-1.5 px-2 font-semibold">{{ $projectMap[$billing->project_id]->name ?? ('#' . $billing->project_id) }}</td>
                            <td class="py-1.5 px-2 font-mono">{{ $billing->period_key }}</td>
                            <td class="py-1.5 px-2 font-mono">{{ number_format($billing->net_amount, 3) }}</td>
                            <td class="py-1.5 px-2 font-mono">{{ number_format($billing->retention_amount, 3) }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="4" class="py-4 text-center text-gray-400">{{ t('لا توجد مستخلصات') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <form action="{{ route('erp.operations.progress_billing.store') }}" method="POST" class="grid grid-cols-2 gap-2 text-xs">
                @csrf
                <select name="project_id" required class="p-2 border rounded-lg bg-gray-50 min-w-0">
                    @foreach($projects as $project)
                        <option value="{{ $project->id }}">{{ $project->name ?? ('#' . $project->id) }}</option>
                    @endforeach
                </select>
                <input type="text" name="period_key" required value="{{ date('Y-m') }}" class="p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                <input type="number" step="0.001" name="gross" required placeholder="{{ t('القيمة الإجمالية') }}" class="p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                <input type="number" step="0.001" name="retention_pct" required value="10" class="p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                <button type="submit" class="col-span-2 py-2 bg-[#1F2E4A] text-white font-bold rounded-lg">{{ t('ترحيل المستخلص') }}</button>
            </form>
        </div>

        <!-- FR-C5 -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 space-y-3">
            <h3 class="font-bold text-sm text-[#1F2E4A]">{{ t('إعادة التزويد وحدود الطلب') }}</h3>
            <div class="overflow-x-auto">
                <table class="w-full text-start text-xs">
                    <thead class="bg-gray-100">
                        <tr>
                            <th class="py-1.5 px-2 text-start">{{ t('الصنف') }}</th>
                            <th class="py-1.5 px-2 text-start">{{ t('المتاح') }}</th>
                            <th class="py-1.5 px-2 text-start">{{ t('نقطة الطلب') }}</th>
                            <th class="py-1.5 px-2 text-start">{{ t('مهلة') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($replenishment as $row)
                        <tr class="border-b">
                            <td class="py-1.5 px-2 font-bold">{{ $row->product_name ?? ('#' . $row->product_id) }}</td>
                            <td class="py-1.5 px-2 font-mono">{{ number_format((float) $row->on_hand, 3) }}</td>
                            <td class="py-1.5 px-2 font-mono">{{ number_format($row->reorder_point, 3) }}</td>
                            <td class="py-1.5 px-2 font-mono">{{ $row->lead_time_days }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="4" class="py-4 text-center text-gray-400">{{ t('لا توجد حدود تزويد') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <form action="{{ route('erp.operations.replenishment.store') }}" method="POST" class="grid grid-cols-2 gap-2 text-xs">
                @csrf
                <select name="product_id" required class="col-span-2 p-2 border rounded-lg bg-gray-50 min-w-0">
                    @foreach($products as $product)
                        <option value="{{ $product->id }}">{{ $product->name }}</option>
                    @endforeach
                </select>
                <input type="number" name="warehouse_id" required value="1" class="p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                <input type="number" step="0.001" name="reorder_point" required placeholder="{{ t('نقطة الطلب') }}" class="p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                <input type="number" step="0.001" name="safety_stock" required placeholder="{{ t('المخزون الآمن') }}" class="p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                <input type="number" name="lead_time_days" required value="7" class="p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                <button type="submit" class="col-span-2 py-2 bg-[#1F2E4A] text-white font-bold rounded-lg">{{ t('حفظ الحدود') }}</button>
            </form>
            <form action="{{ route('erp.operations.replenishment.calc') }}" method="POST" class="grid grid-cols-2 gap-2 text-xs pt-2 border-t">
                @csrf
                <input type="number" step="0.001" name="avg_daily_usage" required placeholder="{{ t('الاستهلاك اليومي') }}" class="p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                <input type="number" name="lead_time_days" required value="7" class="p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                <input type="number" step="0.001" name="safety_stock" required placeholder="{{ t('المخزون الآمن') }}" class="p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                <input type="number" step="0.001" name="on_hand" required placeholder="{{ t('المتاح') }}" class="p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                <button type="submit" class="col-span-2 py-1.5 bg-gray-800 text-white font-bold rounded">{{ t('احتساب الكمية المقترحة') }}</button>
            </form>
        </div>

        <!-- FR-C6 -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 space-y-3">
            <h3 class="font-bold text-sm text-[#1F2E4A]">{{ t('طابور البيع دون اتصال') }}</h3>
            <div class="overflow-x-auto">
                <table class="w-full text-start text-xs">
                    <thead class="bg-gray-100">
                        <tr>
                            <th class="py-1.5 px-2 text-start">{{ t('الجهاز') }}</th>
                            <th class="py-1.5 px-2 text-start">{{ t('التسلسل') }}</th>
                            <th class="py-1.5 px-2 text-start">{{ t('الحالة') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($offlineQueue as $item)
                        <tr class="border-b">
                            <td class="py-1.5 px-2 font-mono">{{ $item->terminal_id }}</td>
                            <td class="py-1.5 px-2 font-mono">{{ $item->local_seq }}</td>
                            <td class="py-1.5 px-2">{{ $item->status }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="3" class="py-4 text-center text-gray-400">{{ t('الطابور فارغ') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <form action="{{ route('erp.operations.pos_offline.store') }}" method="POST" class="grid grid-cols-2 gap-2 text-xs">
                @csrf
                <input type="text" name="terminal_id" required value="POS-1" class="p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                <input type="number" name="local_seq" required placeholder="{{ t('التسلسل المحلي') }}" class="p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                <input type="number" step="0.001" name="total" required placeholder="{{ t('إجمالي الفاتورة') }}" class="p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                <input type="number" step="0.001" name="cap" value="500" class="p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                <button type="submit" class="col-span-2 py-2 bg-[#1F2E4A] text-white font-bold rounded-lg">{{ t('إدراج في الطابور') }}</button>
            </form>
        </div>
    </div>
</div>

<!-- Hidden A4 Work Orders Summary & Single Work Order Print Targets (watheeqPrint) -->
<div id="printableWorkOrdersListA4" class="hidden bg-white text-gray-900 p-6 space-y-4" dir="{{ $isEn ? 'ltr' : 'rtl' }}">
    <div class="flex justify-between items-start border-b-2 border-[#1F2E4A] pb-3">
        <div>
            <h2 class="text-lg font-black text-[#1F2E4A]">{{ $companyDisplayName }}</h2>
            @if(!empty($tenant->tax_number))
                <div class="text-xs font-mono text-gray-600">{{ t('الرقم الضريبي:') }} {{ $tenant->tax_number }}</div>
            @endif
        </div>
        <div class="text-end">
            <div class="text-base font-black text-[#1F2E4A]">{{ t('سجل أوامر الإنتاج وتحميل التكلفة') }}</div>
            <div class="text-xs font-mono text-gray-500">{{ t('تاريخ الطباعة:') }} {{ date('Y-m-d H:i') }}</div>
        </div>
    </div>
    <table class="w-full text-start border-collapse border border-gray-300 text-xs">
        <thead class="bg-[#1F2E4A] text-white">
            <tr>
                <th class="p-2 border border-gray-300 text-start">#</th>
                <th class="p-2 border border-gray-300 text-start">{{ t('الصنف') }}</th>
                <th class="p-2 border border-gray-300 text-end">{{ t('الكمية') }}</th>
                <th class="p-2 border border-gray-300 text-end">{{ t('المواد') }}</th>
                <th class="p-2 border border-gray-300 text-end">{{ t('العمالة') }}</th>
                <th class="p-2 border border-gray-300 text-end">{{ t('الصناعية') }}</th>
                <th class="p-2 border border-gray-300 text-end">{{ t('الإجمالي') }}</th>
                <th class="p-2 border border-gray-300 text-start">{{ t('القيد') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($workOrders as $order)
                <tr>
                    <td class="p-2 border border-gray-300 font-mono">WO-{{ $order->id }}</td>
                    <td class="p-2 border border-gray-300 font-bold">{{ $productMap[$order->product_id]->name ?? ('#' . $order->product_id) }}</td>
                    <td class="p-2 border border-gray-300 font-mono text-end">{{ number_format((float) $order->qty_completed, 3) }}</td>
                    <td class="p-2 border border-gray-300 font-mono text-end">{{ number_format((float) $order->material_cost, 3) }}</td>
                    <td class="p-2 border border-gray-300 font-mono text-end">{{ number_format((float) $order->labour_cost, 3) }}</td>
                    <td class="p-2 border border-gray-300 font-mono text-end">{{ number_format((float) $order->overhead_cost, 3) }}</td>
                    <td class="p-2 border border-gray-300 font-mono font-bold text-end">{{ number_format((float) ($order->material_cost + $order->labour_cost + $order->overhead_cost), 3) }} {{ $currency }}</td>
                    <td class="p-2 border border-gray-300 font-mono">{{ $order->journal_entry_id ?? '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>

<div id="printableSingleWorkOrderA4" class="hidden bg-white text-gray-900 p-6 space-y-4" dir="{{ $isEn ? 'ltr' : 'rtl' }}">
    <div class="flex justify-between items-start border-b-2 border-[#1F2E4A] pb-3">
        <div>
            <h2 class="text-lg font-black text-[#1F2E4A]">{{ $companyDisplayName }}</h2>
            @if(!empty($tenant->tax_number))
                <div class="text-xs font-mono text-gray-600">{{ t('الرقم الضريبي:') }} {{ $tenant->tax_number }}</div>
            @endif
        </div>
        <div class="text-end">
            <div class="text-base font-black text-[#1F2E4A]">{{ t('بطاقة أمر إنتاج') }}</div>
            <div class="text-sm font-mono font-bold text-gray-700" id="woPrintCode">WO-#</div>
            <div class="text-xs font-mono text-gray-500">{{ t('تاريخ الطباعة:') }} {{ date('Y-m-d H:i') }}</div>
        </div>
    </div>
    <table class="w-full text-start border-collapse border border-gray-300 text-xs">
        <tbody>
            <tr>
                <th class="p-2.5 border border-gray-300 bg-gray-100 w-1/3 text-start">{{ t('الصنف') }}</th>
                <td class="p-2.5 border border-gray-300 font-bold" id="woPrintProduct"></td>
            </tr>
            <tr>
                <th class="p-2.5 border border-gray-300 bg-gray-100 text-start">{{ t('الكمية') }}</th>
                <td class="p-2.5 border border-gray-300 font-mono font-bold" id="woPrintQty"></td>
            </tr>
            <tr>
                <th class="p-2.5 border border-gray-300 bg-gray-100 text-start">{{ t('المواد') }}</th>
                <td class="p-2.5 border border-gray-300 font-mono" id="woPrintMaterial"></td>
            </tr>
            <tr>
                <th class="p-2.5 border border-gray-300 bg-gray-100 text-start">{{ t('العمالة') }}</th>
                <td class="p-2.5 border border-gray-300 font-mono" id="woPrintLabour"></td>
            </tr>
            <tr>
                <th class="p-2.5 border border-gray-300 bg-gray-100 text-start">{{ t('الصناعية') }}</th>
                <td class="p-2.5 border border-gray-300 font-mono" id="woPrintOverhead"></td>
            </tr>
            <tr>
                <th class="p-2.5 border border-gray-300 bg-gray-100 text-start">{{ t('التكلفة الإجمالية') }}</th>
                <td class="p-2.5 border border-gray-300 font-mono font-black text-emerald-700" id="woPrintTotal"></td>
            </tr>
            <tr>
                <th class="p-2.5 border border-gray-300 bg-gray-100 text-start">{{ t('تكلفة الوحدة') }}</th>
                <td class="p-2.5 border border-gray-300 font-mono font-bold" id="woPrintUnit"></td>
            </tr>
            <tr>
                <th class="p-2.5 border border-gray-300 bg-gray-100 text-start">{{ t('الحالة') }}</th>
                <td class="p-2.5 border border-gray-300 font-bold" id="woPrintStatus"></td>
            </tr>
            <tr>
                <th class="p-2.5 border border-gray-300 bg-gray-100 text-start">{{ t('القيد') }}</th>
                <td class="p-2.5 border border-gray-300 font-mono" id="woPrintJe"></td>
            </tr>
        </tbody>
    </table>
    <div class="grid grid-cols-2 gap-8 pt-6 text-center text-[11px] text-gray-600">
        <div class="border-t border-gray-400 pt-2">{{ t('مسؤول الإنتاج') }}</div>
        <div class="border-t border-gray-400 pt-2">{{ t('اعتماد الإدارة المالية') }}</div>
    </div>
</div>

<script>
const opsCurrencyCode = @json($currency);

function printSingleWorkOrder(btn) {
    if (!btn) return;
    document.getElementById('woPrintCode').textContent = 'WO-' + (btn.dataset.woId || '');
    document.getElementById('woPrintProduct').textContent = btn.dataset.woProduct || '';
    document.getElementById('woPrintQty').textContent = btn.dataset.woQty || '0.000';
    document.getElementById('woPrintMaterial').textContent = (btn.dataset.woMaterial || '0.000') + ' ' + opsCurrencyCode;
    document.getElementById('woPrintLabour').textContent = (btn.dataset.woLabour || '0.000') + ' ' + opsCurrencyCode;
    document.getElementById('woPrintOverhead').textContent = (btn.dataset.woOverhead || '0.000') + ' ' + opsCurrencyCode;
    document.getElementById('woPrintTotal').textContent = (btn.dataset.woTotal || '0.000') + ' ' + opsCurrencyCode;
    document.getElementById('woPrintUnit').textContent = (btn.dataset.woUnit || '0.000') + ' ' + opsCurrencyCode;
    document.getElementById('woPrintStatus').textContent = btn.dataset.woStatus || '';
    document.getElementById('woPrintJe').textContent = btn.dataset.woJe || '—';

    if (typeof window.watheeqPrint === 'function') {
        window.watheeqPrint('printableSingleWorkOrderA4', 'a4');
    }
}
</script>
@endsection
