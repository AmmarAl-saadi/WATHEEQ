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
    $offlineStatusLabels = [
        'queued' => t('في الانتظار'),
        'replayed' => t('تم الترحيل'),
        'synced' => t('متزامن'),
        'failed' => t('فشل'),
    ];
    $activeAssets = ($assets ?? collect())->filter(fn($a) => ($a->status ?? 'active') !== 'disposed');
    $assetMap = ($assets ?? collect())->keyBy('id');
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
                            <td class="py-1.5 px-2 font-mono"><span class="bidi-ltr">{{ $shift->start_time }}</span></td>
                            <td class="py-1.5 px-2 font-mono"><span class="bidi-ltr">{{ $shift->end_time }}</span></td>
                            <td class="py-1.5 px-2 font-mono"><span class="bidi-ltr">{{ $shift->grace_minutes }}</span></td>
                        </tr>
                        @empty
                        <tr><td colspan="4" class="py-4 text-center text-gray-400">{{ t('لا توجد ورديات') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <form action="{{ route('erp.operations.shifts.store') }}" method="POST" class="grid grid-cols-2 gap-2 text-xs">
                @csrf
                <div class="col-span-2">
                    <label class="block font-bold text-gray-700 mb-1">{{ t('اسم الوردية') }}</label>
                    <input type="text" name="name" value="{{ old('name') }}" required placeholder="{{ t('اسم الوردية') }}" class="w-full p-2 border rounded-lg bg-gray-50 min-w-0">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('من الساعة') }}</label>
                    <input type="time" name="start_time" value="{{ old('start_time') }}" required class="w-full p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('إلى الساعة') }}</label>
                    <input type="time" name="end_time" value="{{ old('end_time') }}" required class="w-full p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('دقائق السماحية') }}</label>
                    <input type="number" name="grace_minutes" value="{{ old('grace_minutes', 15) }}" min="0" class="w-full p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                </div>
                <label class="flex items-end pb-2 gap-2 text-[11px] font-semibold">
                    <input type="checkbox" name="crosses_midnight" value="1" {{ old('crosses_midnight') ? 'checked' : '' }}> {{ t('يعبر منتصف الليل') }}
                </label>
                <button type="submit" class="col-span-2 py-2 bg-[#1F2E4A] text-white font-bold rounded-lg">{{ t('حفظ الوردية') }}</button>
            </form>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2 border-t">
                <form action="{{ route('erp.operations.shift_minutes') }}" method="POST" class="space-y-2 text-xs">
                    @csrf
                    <label class="block font-bold text-gray-700">{{ t('وقت الدخول') }}</label>
                    <input type="text" name="in_time" value="{{ old('in_time') }}" required placeholder="{{ t('دخول 2026-06-01 22:00') }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono">
                    <label class="block font-bold text-gray-700">{{ t('وقت الخروج') }}</label>
                    <input type="text" name="out_time" value="{{ old('out_time') }}" required placeholder="{{ t('خروج 2026-06-02 06:00') }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono">
                    <button type="submit" class="w-full py-1.5 bg-gray-800 text-white font-bold rounded">{{ t('احتساب الدقائق') }}</button>
                </form>
                <form action="{{ route('erp.operations.attendance.import') }}" method="POST" enctype="multipart/form-data" class="space-y-2 text-xs">
                    @csrf
                    <label class="block font-bold text-gray-700">{{ t('اسم جهاز البصمة') }}</label>
                    <input type="text" name="device_name" value="{{ old('device_name') }}" required placeholder="{{ t('اسم جهاز البصمة') }}" class="w-full p-2 border rounded-lg bg-gray-50">
                    <label class="block font-bold text-gray-700">{{ t('ملف الحضور (CSV/TXT)') }}</label>
                    <input type="file" name="file" required accept=".csv,.txt" class="w-full p-1.5 border rounded-lg bg-gray-50 text-[10px]">
                    <div class="text-[10px] text-gray-500 leading-relaxed">
                        {{ t('التنسيق المدعوم:') }}
                        <span class="font-mono bidi-ltr">employee_code,in_time,out_time</span>
                        {{ t('أو') }}
                        <span class="font-mono bidi-ltr">employee_code,punch_at,direction</span>
                    </div>
                    <button type="submit" class="w-full py-1.5 bg-[#1F2E4A] text-white font-bold rounded">{{ t('استيراد البصمات') }}</button>
                </form>
            </div>
            @if($imports->isNotEmpty())
                <div class="text-[11px] text-gray-500">
                    {{ t('آخر استيراد:') }} {{ $imports->first()->device_name }} — <span class="bidi-ltr font-mono">{{ $imports->first()->rows_imported }} / {{ $imports->first()->rows_read }}</span>
                </div>
            @endif
        </div>

        <!-- FR-C2 (QA-073) -->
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
                            <td class="py-1.5 px-2 font-semibold">{{ $assetMap[$disposal->asset_id]->name ?? ('#' . $disposal->asset_id) }}</td>
                            <td class="py-1.5 px-2 font-mono"><span class="bidi-ltr">{{ number_format((float) $disposal->net_book_value, 3) }}</span></td>
                            <td class="py-1.5 px-2 font-mono {{ $disposal->gain_loss < 0 ? 'text-rose-700' : 'text-emerald-700' }}"><span class="bidi-ltr">{{ number_format((float) $disposal->gain_loss, 3) }}</span></td>
                        </tr>
                        @empty
                        <tr><td colspan="3" class="py-4 text-center text-gray-400">{{ t('لا توجد عمليات استبعاد') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <form action="{{ route('erp.operations.disposals.store') }}" method="POST" class="grid grid-cols-2 gap-2 text-xs">
                @csrf
                <div class="col-span-2">
                    <label class="block font-bold text-gray-700 mb-1">{{ t('الأصل الثابت') }}</label>
                    @if($activeAssets->isNotEmpty())
                        <select name="asset_id" id="disposalAssetSelect" required class="w-full p-2 border rounded-lg bg-gray-50 min-w-0" onchange="var o=this.options[this.selectedIndex]; if(o){ document.getElementById('disposalCostInput').value=o.dataset.cost||'0.000'; document.getElementById('disposalAccumInput').value=o.dataset.accum||'0.000'; }">
                            @foreach($activeAssets as $asset)
                                <option value="{{ $asset->id }}"
                                    data-cost="{{ number_format((float) ($asset->purchase_cost ?? $asset->cost ?? 0), 3, '.', '') }}"
                                    data-accum="{{ number_format((float) ($asset->accumulated_depreciation ?? 0), 3, '.', '') }}"
                                    {{ (string) old('asset_id') === (string) $asset->id ? 'selected' : '' }}>
                                    {{ $asset->name ?? ('#' . $asset->id) }} ({{ $asset->code ?? ('#' . $asset->id) }})
                                </option>
                            @endforeach
                        </select>
                    @else
                        <input type="number" name="asset_id" value="{{ old('asset_id') }}" required placeholder="{{ t('رقم الأصل') }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                    @endif
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('نوع الاستبعاد') }}</label>
                    <select name="kind" class="w-full p-2 border rounded-lg bg-gray-50 min-w-0">
                        <option value="sale" {{ old('kind') === 'sale' ? 'selected' : '' }}>{{ t('بيع') }}</option>
                        <option value="scrap" {{ old('kind') === 'scrap' ? 'selected' : '' }}>{{ t('تكهين') }}</option>
                        <option value="trade_in" {{ old('kind') === 'trade_in' ? 'selected' : '' }}>{{ t('استبدال') }}</option>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('تاريخ الاستبعاد') }}</label>
                    <input type="date" name="disposal_date" required value="{{ old('disposal_date', date('Y-m-d')) }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('التكلفة الدفترية') }}</label>
                    <input type="number" step="0.001" min="0" id="disposalCostInput" name="cost" value="{{ old('cost', $activeAssets->isNotEmpty() ? number_format((float) ($activeAssets->first()->purchase_cost ?? $activeAssets->first()->cost ?? 0), 3, '.', '') : '') }}" required placeholder="{{ t('التكلفة') }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('مجمع الإهلاك') }}</label>
                    <input type="number" step="0.001" min="0" id="disposalAccumInput" name="accumulated_depreciation" value="{{ old('accumulated_depreciation', $activeAssets->isNotEmpty() ? number_format((float) ($activeAssets->first()->accumulated_depreciation ?? 0), 3, '.', '') : '0.000') }}" required placeholder="{{ t('مجمع الإهلاك') }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                </div>
                <div class="col-span-2">
                    <label class="block font-bold text-gray-700 mb-1">{{ t('العائد (ثمن البيع)') }} (<span class="bidi-ltr">{{ $currency }}</span>)</label>
                    <input type="number" step="0.001" min="0" name="proceeds" value="{{ old('proceeds', '0.000') }}" required placeholder="{{ t('العائد') }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                </div>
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
                            <td class="py-1.5 px-2 font-mono"><span class="bidi-ltr">{{ $woQty }}</span></td>
                            <td class="py-1.5 px-2 font-mono"><span class="bidi-ltr">{{ $woTotal }}</span></td>
                            <td class="py-1.5 px-2 font-mono"><span class="bidi-ltr">{{ $order->journal_entry_id ?? '—' }}</span></td>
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
                <div class="col-span-2">
                    <label class="block font-bold text-gray-700 mb-1">{{ t('الصنف المنتج') }}</label>
                    <select name="product_id" required class="w-full p-2 border rounded-lg bg-gray-50 min-w-0">
                        @foreach($products as $product)
                            <option value="{{ $product->id }}" {{ (string) old('product_id') === (string) $product->id ? 'selected' : '' }}>{{ $product->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('الكمية') }}</label>
                    <input type="number" step="0.001" min="0.001" name="qty" value="{{ old('qty') }}" required placeholder="{{ t('الكمية') }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('تكلفة المواد') }}</label>
                    <input type="number" step="0.001" min="0" name="material_cost" value="{{ old('material_cost') }}" required placeholder="{{ t('المواد') }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('تكلفة العمالة') }}</label>
                    <input type="number" step="0.001" min="0" name="labour_cost" value="{{ old('labour_cost') }}" required placeholder="{{ t('العمالة') }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('التكاليف الصناعية') }}</label>
                    <input type="number" step="0.001" min="0" name="overhead_cost" value="{{ old('overhead_cost') }}" required placeholder="{{ t('الصناعية') }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                </div>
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
                            <td class="py-1.5 px-2 font-mono"><span class="bidi-ltr">{{ $billing->period_key }}</span></td>
                            <td class="py-1.5 px-2 font-mono"><span class="bidi-ltr">{{ number_format((float) $billing->net_amount, 3) }}</span></td>
                            <td class="py-1.5 px-2 font-mono"><span class="bidi-ltr">{{ number_format((float) $billing->retention_amount, 3) }}</span></td>
                        </tr>
                        @empty
                        <tr><td colspan="4" class="py-4 text-center text-gray-400">{{ t('لا توجد مستخلصات') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <form action="{{ route('erp.operations.progress_billing.store') }}" method="POST" class="grid grid-cols-2 gap-2 text-xs">
                @csrf
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('المشروع') }}</label>
                    <select name="project_id" required class="w-full p-2 border rounded-lg bg-gray-50 min-w-0">
                        @foreach($projects as $project)
                            <option value="{{ $project->id }}" {{ (string) old('project_id') === (string) $project->id ? 'selected' : '' }}>{{ $project->name ?? ('#' . $project->id) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('الفترة (YYYY-MM)') }}</label>
                    <input type="text" name="period_key" required value="{{ old('period_key', date('Y-m')) }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('القيمة الإجمالية') }}</label>
                    <input type="number" step="0.001" min="0.001" name="gross" value="{{ old('gross') }}" required placeholder="{{ t('القيمة الإجمالية') }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('نسبة المحتجز (%)') }}</label>
                    <input type="number" step="0.001" min="0" max="100" name="retention_pct" required value="{{ old('retention_pct', '10') }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                </div>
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
                            <td class="py-1.5 px-2 font-mono"><span class="bidi-ltr">{{ number_format((float) $row->on_hand, 3) }}</span></td>
                            <td class="py-1.5 px-2 font-mono"><span class="bidi-ltr">{{ number_format((float) $row->reorder_point, 3) }}</span></td>
                            <td class="py-1.5 px-2 font-mono"><span class="bidi-ltr">{{ $row->lead_time_days }}</span></td>
                        </tr>
                        @empty
                        <tr><td colspan="4" class="py-4 text-center text-gray-400">{{ t('لا توجد حدود تزويد') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <form action="{{ route('erp.operations.replenishment.store') }}" method="POST" class="grid grid-cols-2 gap-2 text-xs">
                @csrf
                <div class="col-span-2">
                    <label class="block font-bold text-gray-700 mb-1">{{ t('الصنف') }}</label>
                    <select name="product_id" required class="w-full p-2 border rounded-lg bg-gray-50 min-w-0">
                        @foreach($products as $product)
                            <option value="{{ $product->id }}" {{ (string) old('product_id') === (string) $product->id ? 'selected' : '' }}>{{ $product->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('رقم المستودع') }}</label>
                    <input type="number" name="warehouse_id" required value="{{ old('warehouse_id', 1) }}" min="1" class="w-full p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('نقطة الطلب') }}</label>
                    <input type="number" step="0.001" min="0" name="reorder_point" value="{{ old('reorder_point') }}" required placeholder="{{ t('نقطة الطلب') }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('المخزون الآمن') }}</label>
                    <input type="number" step="0.001" min="0" name="safety_stock" value="{{ old('safety_stock') }}" required placeholder="{{ t('المخزون الآمن') }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('مهلة التوريد (أيام)') }}</label>
                    <input type="number" name="lead_time_days" required min="0" value="{{ old('lead_time_days', 7) }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                </div>
                <button type="submit" class="col-span-2 py-2 bg-[#1F2E4A] text-white font-bold rounded-lg">{{ t('حفظ الحدود') }}</button>
            </form>
            <form action="{{ route('erp.operations.replenishment.calc') }}" method="POST" class="grid grid-cols-2 gap-2 text-xs pt-2 border-t">
                @csrf
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('الاستهلاك اليومي') }}</label>
                    <input type="number" step="0.001" min="0" name="avg_daily_usage" value="{{ old('avg_daily_usage') }}" required placeholder="{{ t('الاستهلاك اليومي') }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('مهلة التوريد (أيام)') }}</label>
                    <input type="number" name="lead_time_days" required min="0" value="{{ old('lead_time_days', 7) }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('المخزون الآمن') }}</label>
                    <input type="number" step="0.001" min="0" name="safety_stock" value="{{ old('safety_stock') }}" required placeholder="{{ t('المخزون الآمن') }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('المتاح حالياً') }}</label>
                    <input type="number" step="0.001" min="0" name="on_hand" value="{{ old('on_hand') }}" required placeholder="{{ t('المتاح') }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                </div>
                <button type="submit" class="col-span-2 py-1.5 bg-gray-800 text-white font-bold rounded">{{ t('احتساب الكمية المقترحة') }}</button>
            </form>
        </div>

        <!-- FR-C6 (QA-057) -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 space-y-3">
            <h3 class="font-bold text-sm text-[#1F2E4A]">{{ t('طابور البيع دون اتصال') }}</h3>
            <div class="overflow-x-auto">
                <table class="w-full text-start text-xs">
                    <thead class="bg-gray-100">
                        <tr>
                            <th class="py-1.5 px-2 text-start">{{ t('الجهاز') }}</th>
                            <th class="py-1.5 px-2 text-start">{{ t('التسلسل') }}</th>
                            <th class="py-1.5 px-2 text-start">{{ t('الحالة') }}</th>
                            <th class="py-1.5 px-2 text-center">{{ t('إجراء') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($offlineQueue as $item)
                        <tr class="border-b">
                            <td class="py-1.5 px-2 font-mono"><span class="bidi-ltr">{{ $item->terminal_id }}</span></td>
                            <td class="py-1.5 px-2 font-mono"><span class="bidi-ltr">{{ $item->local_seq }}</span></td>
                            <td class="py-1.5 px-2">{{ $offlineStatusLabels[$item->status] ?? $item->status }}</td>
                            <td class="py-1.5 px-2 text-center">
                                @if($item->status === 'queued')
                                    <form action="{{ route('erp.operations.pos_offline.replay', ['id' => $item->id]) }}" method="POST" class="inline">
                                        @csrf
                                        <button type="submit" class="px-2 py-0.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded text-[11px] font-bold whitespace-nowrap">
                                            {{ t('إعادة الترحيل') }}
                                        </button>
                                    </form>
                                @else
                                    <span class="text-[11px] text-emerald-700 font-semibold">—</span>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="4" class="py-4 text-center text-gray-400">{{ t('الطابور فارغ') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <form action="{{ route('erp.operations.pos_offline.store') }}" method="POST" class="grid grid-cols-2 gap-2 text-xs">
                @csrf
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('معرّف الجهاز') }}</label>
                    <input type="text" name="terminal_id" required value="{{ old('terminal_id', 'POS-1') }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('التسلسل المحلي') }}</label>
                    <input type="number" name="local_seq" value="{{ old('local_seq') }}" required placeholder="{{ t('التسلسل المحلي') }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('إجمالي الفاتورة') }}</label>
                    <input type="number" step="0.001" min="0" name="total" value="{{ old('total') }}" required placeholder="{{ t('إجمالي الفاتورة') }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('السقف المسموح') }}</label>
                    <input type="number" step="0.001" min="0" name="cap" value="{{ old('cap', '500') }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                </div>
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
                <div class="text-xs font-mono text-gray-600">{{ t('الرقم الضريبي:') }} <span class="bidi-ltr">{{ $tenant->tax_number }}</span></div>
            @endif
        </div>
        <div class="text-end">
            <div class="text-base font-black text-[#1F2E4A]">{{ t('سجل أوامر الإنتاج وتحميل التكلفة') }}</div>
            <div class="text-xs font-mono text-gray-500">{{ t('تاريخ الطباعة:') }} <span class="bidi-ltr">{{ date('Y-m-d H:i') }}</span></div>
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
                    <td class="p-2 border border-gray-300 font-mono"><span class="bidi-ltr">WO-{{ $order->id }}</span></td>
                    <td class="p-2 border border-gray-300 font-bold">{{ $productMap[$order->product_id]->name ?? ('#' . $order->product_id) }}</td>
                    <td class="p-2 border border-gray-300 font-mono text-end"><span class="bidi-ltr">{{ number_format((float) $order->qty_completed, 3) }}</span></td>
                    <td class="p-2 border border-gray-300 font-mono text-end"><span class="bidi-ltr">{{ number_format((float) $order->material_cost, 3) }}</span></td>
                    <td class="p-2 border border-gray-300 font-mono text-end"><span class="bidi-ltr">{{ number_format((float) $order->labour_cost, 3) }}</span></td>
                    <td class="p-2 border border-gray-300 font-mono text-end"><span class="bidi-ltr">{{ number_format((float) $order->overhead_cost, 3) }}</span></td>
                    <td class="p-2 border border-gray-300 font-mono font-bold text-end"><span class="bidi-ltr">{{ number_format((float) ($order->material_cost + $order->labour_cost + $order->overhead_cost), 3) }} {{ $currency }}</span></td>
                    <td class="p-2 border border-gray-300 font-mono"><span class="bidi-ltr">{{ $order->journal_entry_id ?? '—' }}</span></td>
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
                <div class="text-xs font-mono text-gray-600">{{ t('الرقم الضريبي:') }} <span class="bidi-ltr">{{ $tenant->tax_number }}</span></div>
            @endif
        </div>
        <div class="text-end">
            <div class="text-base font-black text-[#1F2E4A]">{{ t('بطاقة أمر إنتاج') }}</div>
            <div class="text-sm font-mono font-bold text-gray-700 bidi-ltr" id="woPrintCode">WO-#</div>
            <div class="text-xs font-mono text-gray-500">{{ t('تاريخ الطباعة:') }} <span class="bidi-ltr">{{ date('Y-m-d H:i') }}</span></div>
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
                <td class="p-2.5 border border-gray-300 font-mono font-bold bidi-ltr" id="woPrintQty"></td>
            </tr>
            <tr>
                <th class="p-2.5 border border-gray-300 bg-gray-100 text-start">{{ t('المواد') }}</th>
                <td class="p-2.5 border border-gray-300 font-mono bidi-ltr" id="woPrintMaterial"></td>
            </tr>
            <tr>
                <th class="p-2.5 border border-gray-300 bg-gray-100 text-start">{{ t('العمالة') }}</th>
                <td class="p-2.5 border border-gray-300 font-mono bidi-ltr" id="woPrintLabour"></td>
            </tr>
            <tr>
                <th class="p-2.5 border border-gray-300 bg-gray-100 text-start">{{ t('الصناعية') }}</th>
                <td class="p-2.5 border border-gray-300 font-mono bidi-ltr" id="woPrintOverhead"></td>
            </tr>
            <tr>
                <th class="p-2.5 border border-gray-300 bg-gray-100 text-start">{{ t('التكلفة الإجمالية') }}</th>
                <td class="p-2.5 border border-gray-300 font-mono font-black text-emerald-700 bidi-ltr" id="woPrintTotal"></td>
            </tr>
            <tr>
                <th class="p-2.5 border border-gray-300 bg-gray-100 text-start">{{ t('تكلفة الوحدة') }}</th>
                <td class="p-2.5 border border-gray-300 font-mono font-bold bidi-ltr" id="woPrintUnit"></td>
            </tr>
            <tr>
                <th class="p-2.5 border border-gray-300 bg-gray-100 text-start">{{ t('الحالة') }}</th>
                <td class="p-2.5 border border-gray-300 font-bold" id="woPrintStatus"></td>
            </tr>
            <tr>
                <th class="p-2.5 border border-gray-300 bg-gray-100 text-start">{{ t('القيد') }}</th>
                <td class="p-2.5 border border-gray-300 font-mono bidi-ltr" id="woPrintJe"></td>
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
