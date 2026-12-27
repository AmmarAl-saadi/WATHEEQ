@extends('layouts.app')

@section('title', t('بطاقة صنف مادة ومستودع | وثيق ERP'))

@section('content')
@php
    $isEn = app()->getLocale() === 'en';
    $currency = $tenant->currency ?? 'JOD';
    $isEdit = !empty($editProduct);
    $p = $editProduct;
    $formAction = $isEdit ? route('erp.products.update', $p->id) : route('erp.products.store');
    $defaultTax = (float) ($tenant->tax_rate ?? 16);
    $curWarehouse = old('warehouse', $p->warehouse ?? ($warehouses[0] ?? 'المستودع الرئيسي'));
    $warehouseList = array_values(array_unique(array_merge($warehouses ?? ['المستودع الرئيسي'], [$curWarehouse])));
@endphp
<div class="space-y-3 font-sans text-xs min-w-0 max-w-full" dir="{{ $isEn ? 'ltr' : 'rtl' }}">

    <form method="POST" action="{{ $formAction }}" id="watheeqProductForm">
        @csrf
        @if($isEdit)
            @method('PUT')
            <input type="hidden" name="_redirect" value="editor">
        @endif

        <!-- Top Tool Command Ribbon (Live DB Navigation — Zero Dead Buttons) -->
        <div class="bg-white p-2.5 rounded-xl border border-gray-200 shadow-sm flex flex-wrap items-center justify-between gap-2 no-print">
            <div class="flex items-center gap-1.5 flex-wrap">
                @if(!empty($navIds['first']))
                    <a href="{{ route('erp.products.editor', ['id' => $navIds['first']]) }}" title="{{ t('الأول') }}" class="px-2.5 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border font-mono">|&lt;&lt;</a>
                @endif
                @if(!empty($navIds['prev']))
                    <a href="{{ route('erp.products.editor', ['id' => $navIds['prev']]) }}" title="{{ t('السابق') }}" class="px-2.5 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border font-mono">&lt;&lt;</a>
                @endif
                @if(($allProducts ?? collect())->isNotEmpty())
                    <select onchange="if(this.value){window.location.href=this.value;}" class="px-2.5 py-1.5 bg-sky-50 hover:bg-sky-100 text-sky-900 rounded font-bold border border-sky-200 max-w-[200px]">
                        <option value="">{{ t('استعلام عن صنف...') }}</option>
                        @foreach($allProducts as $item)
                            <option value="{{ route('erp.products.editor', ['id' => $item->id]) }}" @selected($isEdit && (int) $p->id === (int) $item->id)>
                                {{ $item->code }} — {{ ($isEn && !empty($item->name_en)) ? $item->name_en : $item->name }}
                            </option>
                        @endforeach
                    </select>
                @endif
                @if(!empty($navIds['next']))
                    <a href="{{ route('erp.products.editor', ['id' => $navIds['next']]) }}" title="{{ t('التالي') }}" class="px-2.5 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border font-mono">&gt;&gt;</a>
                @endif
                @if(!empty($navIds['last']))
                    <a href="{{ route('erp.products.editor', ['id' => $navIds['last']]) }}" title="{{ t('الأخير') }}" class="px-2.5 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border font-mono">&gt;&gt;|</a>
                @endif

                <div class="h-6 w-px bg-gray-300 mx-1"></div>

                <button type="submit" class="px-4 py-1.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded font-bold shadow-sm transition inline-flex items-center gap-1">
                    <i class="bi bi-check2-circle"></i> {{ $isEdit ? t('تحديث البطاقة') : t('حفظ') }}
                </button>
                <a href="{{ route('erp.products.editor') }}" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                    {{ t('جديد') }}
                </a>
                <button type="button" onclick="watheeqPrint('printableProductCard', 'a4')" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition inline-flex items-center gap-1">
                    <i class="bi bi-printer"></i> {{ t('طباعة') }}
                </button>
                <a href="{{ route('erp.products') }}" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                    {{ t('سجل الأصناف') }}
                </a>
            </div>

            <div class="flex items-center gap-2">
                <span class="px-2.5 py-1 {{ $isEdit ? 'bg-amber-500' : 'bg-emerald-600' }} text-white font-bold rounded text-[11px]">
                    {{ $isEdit ? t('تعديل صنف') : t('تعريف مادة') }}
                </span>
                <span class="font-bold text-gray-800 text-sm">
                    {{ t('بطاقة الأصناف والمخزون (Item Master Card)') }}
                </span>
            </div>
        </div>

        <div id="printableProductCard" class="space-y-3 mt-3">
            <!-- Master Document Header Meta Box -->
            <div class="bg-[#F8F9FA] p-3.5 rounded-xl border border-gray-200 shadow-sm space-y-2.5">
                <div class="grid grid-cols-1 md:grid-cols-12 gap-2.5 items-center">
                    <div class="md:col-span-3 flex items-center gap-2 min-w-0">
                        <label class="w-24 shrink-0 font-bold text-gray-600 text-start">{{ t('رقم الصنف:') }}</label>
                        <input type="text" name="code" value="{{ old('code', $p->code ?? $nextCode) }}" {{ $isEdit ? 'readonly' : '' }} class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2.5 py-1.5 font-mono font-bold text-gray-800">
                    </div>

                    <div class="md:col-span-6 flex items-center gap-2 min-w-0">
                        <label class="w-24 shrink-0 font-bold text-gray-600 text-start">{{ t('اسم الصنف:') }}</label>
                        <input type="text" name="name" value="{{ old('name', $p->name ?? '') }}" required placeholder="{{ t('مثال: شاشة سامسونج LED 27 بوصة') }}" class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2.5 py-1.5 font-bold text-gray-800">
                    </div>

                    <div class="md:col-span-3 flex items-center gap-2 min-w-0">
                        <label class="w-20 shrink-0 font-bold text-gray-600 text-start">{{ t('عمولة البيع:') }}</label>
                        <input type="number" step="0.01" min="0" max="100" name="commission_rate" value="{{ old('commission_rate', $p->commission_rate ?? '0.00') }}" class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1.5 font-mono text-center">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-12 gap-2.5 items-center">
                    <div class="md:col-span-4 flex items-center gap-2 min-w-0">
                        <label class="w-24 shrink-0 font-bold text-gray-600 text-start">Name (EN):</label>
                        <input type="text" name="name_en" value="{{ old('name_en', $p->name_en ?? '') }}" placeholder="Samsung LED Monitor 27-inch" class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2.5 py-1.5 font-sans text-gray-800">
                    </div>

                    <div class="md:col-span-4 flex items-center gap-2 min-w-0">
                        <label class="w-24 shrink-0 font-bold text-gray-600 text-start">{{ t('الاسم للطباعة:') }}</label>
                        <input type="text" name="print_name" value="{{ old('print_name', $p->print_name ?? '') }}" placeholder="{{ t('الاسم الذي يظهر على فاتورة الزبون...') }}" class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2.5 py-1.5 text-gray-800">
                    </div>

                    <div class="md:col-span-4 flex items-center gap-2 min-w-0">
                        <label class="w-24 shrink-0 font-bold text-gray-600 text-start">{{ t('العلامة التجارية:') }}</label>
                        <input type="text" name="brand" value="{{ old('brand', $p->brand ?? '') }}" placeholder="{{ t('مثال: Samsung, Pfizer...') }}" class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2.5 py-1.5 text-gray-800">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-12 gap-2.5 items-center">
                    <div class="md:col-span-4 flex items-center gap-2 min-w-0">
                        <label class="w-24 shrink-0 font-bold text-gray-600 text-start">{{ t('الباركود:') }}</label>
                        <input type="text" name="barcode" value="{{ old('barcode', $p->barcode ?? '') }}" placeholder="{{ t('اتركه فارغاً للتوليد التلقائي') }}" class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2.5 py-1.5 font-mono font-bold text-[#1F2E4A]">
                    </div>

                    <div class="md:col-span-5 flex flex-wrap items-center gap-2 min-w-0">
                        <label class="w-24 shrink-0 font-bold text-gray-600 text-start">{{ t('الضريبة (%):') }}</label>
                        <input type="number" step="0.01" min="0" max="100" name="tax_rate" id="prodTaxRateInput" value="{{ old('tax_rate', $p->tax_rate ?? $defaultTax) }}" class="w-20 bg-white border border-gray-300 rounded px-2 py-1.5 font-mono font-bold text-center">
                        <input type="hidden" name="is_tax_exempt" value="0">
                        <label class="flex items-center gap-1.5 text-gray-700 cursor-pointer font-bold">
                            <input type="checkbox" name="is_tax_exempt" value="1" @checked(old('is_tax_exempt', $p->is_tax_exempt ?? false)) onchange="if(this.checked){document.getElementById('prodTaxRateInput').value='0.00';}">
                            <span>{{ t('معفى من الضريبة (0%)') }}</span>
                        </label>
                    </div>

                    <div class="md:col-span-3 flex items-center gap-2 min-w-0">
                        <label class="w-20 shrink-0 font-bold text-gray-600 text-start">{{ t('آخر تعديل:') }}</label>
                        <input type="text" value="{{ $p->updated_at ?? date('Y-m-d H:i') }}" readonly class="flex-1 min-w-0 bg-gray-100 border border-gray-300 rounded px-2 py-1.5 font-mono text-[11px] text-gray-500 text-center">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-12 gap-2.5 items-center">
                    <div class="md:col-span-6 flex items-center gap-2 min-w-0">
                        <label class="w-24 shrink-0 font-bold text-gray-600 text-start">{{ t('التصنيف:') }}</label>
                        <input type="text" name="category" value="{{ old('category', $p->category ?? t('عام')) }}" required class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2.5 py-1.5 font-bold text-gray-800">
                    </div>
                    <div class="md:col-span-6 flex items-center gap-2 min-w-0">
                        <label class="w-24 shrink-0 font-bold text-gray-600 text-start">{{ t('الوحدة:') }}</label>
                        <input type="text" name="unit" value="{{ old('unit', $p->unit ?? t('قطعة')) }}" required class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2.5 py-1.5 font-bold text-gray-800">
                    </div>
                </div>
            </div>

            <!-- Live Functional Tabs (Zero Empty Tabs, Zero Hardcoded Mock Data) -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
                <div class="flex border-b text-xs font-bold bg-gray-50/80 overflow-x-auto no-print">
                    <button type="button" onclick="switchProductTab('general')" id="ptabGeneral" class="py-2.5 px-4 border-b-2 border-[#1F2E4A] text-[#1F2E4A] whitespace-nowrap bg-white font-black">
                        {{ t('معلومات الأصناف والتسعير') }}
                    </button>
                    <button type="button" onclick="switchProductTab('units')" id="ptabUnits" class="py-2.5 px-4 border-b-2 border-transparent text-gray-600 hover:text-gray-900 whitespace-nowrap">
                        {{ t('الوحدات المتعددة') }}
                    </button>
                    <button type="button" onclick="switchProductTab('availability')" id="ptabAvailability" class="py-2.5 px-4 border-b-2 border-transparent text-gray-600 hover:text-gray-900 whitespace-nowrap">
                        {{ t('توفر المادة بالمخازن') }}
                    </button>
                    <button type="button" onclick="switchProductTab('expiry')" id="ptabExpiry" class="py-2.5 px-4 border-b-2 border-transparent text-gray-600 hover:text-gray-900 whitespace-nowrap">
                        {{ t('التشغيلة والصلاحية (Batch/Expiry)') }}
                    </button>
                </div>

                <!-- Tab 1: General Pricing, Costing & Stock Controls -->
                <div id="pcontentGeneral" class="p-4 space-y-4">
                    <div class="grid grid-cols-1 md:grid-cols-12 gap-4">
                        <div class="md:col-span-6 bg-gray-50/70 p-3.5 rounded-xl border border-gray-200 space-y-2.5">
                            <span class="font-bold text-xs text-[#1F2E4A] block border-b pb-1">{{ t('فئات سعر البيع (مفرق، جملة، حدود التسعير):') }}</span>
                            <div class="space-y-2">
                                <div class="flex items-center justify-between gap-2">
                                    <label class="w-28 shrink-0 font-bold text-gray-600 text-start">{{ t('سعر المفرق:') }}</label>
                                    <input type="number" step="0.001" min="0" name="sale_price" value="{{ old('sale_price', isset($p->sale_price) ? number_format((float) $p->sale_price, 3, '.', '') : '0.000') }}" required class="flex-1 min-w-0 bg-white border rounded px-2.5 py-1.5 font-mono font-bold text-emerald-800 text-end">
                                    <span class="px-2 py-1 bg-white border rounded text-[11px] font-mono text-gray-600">{{ $currency }}</span>
                                </div>
                                <div class="flex items-center justify-between gap-2">
                                    <label class="w-28 shrink-0 font-bold text-gray-600 text-start">{{ t('سعر الجملة:') }}</label>
                                    <input type="number" step="0.001" min="0" name="wholesale_price" value="{{ old('wholesale_price', isset($p->wholesale_price) ? number_format((float) $p->wholesale_price, 3, '.', '') : '0.000') }}" class="flex-1 min-w-0 bg-white border rounded px-2.5 py-1.5 font-mono font-bold text-end">
                                    <span class="px-2 py-1 bg-white border rounded text-[11px] font-mono text-gray-600">{{ $currency }}</span>
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <label class="w-28 shrink-0 font-bold text-gray-600 text-start">{{ t('الحد الأدنى للبيع:') }}</label>
                                        <input type="number" step="0.001" min="0" name="min_price" value="{{ old('min_price', isset($p->min_price) ? number_format((float) $p->min_price, 3, '.', '') : '0.000') }}" class="flex-1 min-w-0 bg-white border rounded px-2 py-1.5 font-mono text-end">
                                    </div>
                                    <div class="flex items-center gap-2 min-w-0">
                                        <label class="w-20 shrink-0 font-bold text-gray-600 text-start">{{ t('الحد الأعلى:') }}</label>
                                        <input type="number" step="0.001" min="0" name="max_price" value="{{ old('max_price', isset($p->max_price) ? number_format((float) $p->max_price, 3, '.', '') : '0.000') }}" class="flex-1 min-w-0 bg-white border rounded px-2 py-1.5 font-mono text-end">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="md:col-span-6 bg-gray-50/70 p-3.5 rounded-xl border border-gray-200 space-y-2.5">
                            <span class="font-bold text-xs text-[#1F2E4A] block border-b pb-1">{{ t('التكلفة والضبط المخزني:') }}</span>
                            <div class="space-y-2">
                                <div class="flex items-center justify-between gap-2">
                                    <label class="w-32 shrink-0 font-bold text-gray-600 text-start">{{ t('سعر التكلفة الابتدائي:') }}</label>
                                    <input type="number" step="0.001" min="0" name="cost_price" value="{{ old('cost_price', isset($p->cost_price) ? number_format((float) $p->cost_price, 3, '.', '') : '0.000') }}" required class="flex-1 min-w-0 bg-white border rounded px-2.5 py-1.5 font-mono font-bold text-end">
                                    <span class="px-2 py-1 bg-white border rounded text-[11px] font-mono text-gray-600">{{ $currency }}</span>
                                </div>
                                <div class="flex items-center justify-between gap-2">
                                    <label class="w-32 shrink-0 font-bold text-gray-600 text-start">{{ t('هل له نظام سيريال:') }}</label>
                                    <select name="has_serial" class="flex-1 min-w-0 bg-white border rounded px-2 py-1.5 font-bold">
                                        <option value="0" @selected((string) old('has_serial', $p->has_serial ?? '0') === '0')>{{ t('لا (بدون سيريال منفرد)') }}</option>
                                        <option value="1" @selected((string) old('has_serial', $p->has_serial ?? '0') === '1')>{{ t('نعم (تتبع السيريال لكل قطعة)') }}</option>
                                    </select>
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <label class="w-32 shrink-0 font-bold text-gray-600 text-start">{{ t('رصيد أول المدة (كمية):') }}</label>
                                        <input type="number" step="0.001" min="0" name="quantity" value="{{ old('quantity', $p->quantity ?? '0') }}" required class="flex-1 min-w-0 bg-white border rounded px-2 py-1.5 font-mono font-black text-center">
                                    </div>
                                    <div class="flex items-center gap-2 min-w-0">
                                        <label class="w-20 shrink-0 font-bold text-gray-600 text-start">{{ t('المستودع:') }}</label>
                                        <select name="warehouse" class="flex-1 min-w-0 bg-white border rounded px-2 py-1.5 font-bold">
                                            @foreach($warehouseList as $wh)
                                                <option value="{{ $wh }}" @selected($curWarehouse === $wh)>{{ $wh }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Bottom Row: Reorder Limits & Profit Factor -->
                    <div class="p-3 bg-blue-50/50 rounded-xl border border-blue-200/60 grid grid-cols-1 md:grid-cols-3 gap-3">
                        <div class="flex items-center gap-2">
                            <label class="font-bold text-blue-950 text-start">{{ t('أقل كمية للتذكير (حد الطلب):') }}</label>
                            <input type="number" step="0.001" min="0" name="min_quantity" value="{{ old('min_quantity', $p->min_quantity ?? '5') }}" required class="w-24 bg-white border rounded px-2 py-1 font-mono font-bold text-center">
                        </div>
                        <div class="flex items-center gap-2">
                            <label class="font-bold text-blue-950 text-start">{{ t('الحد الأقصى للمخزون:') }}</label>
                            <input type="number" step="0.001" min="0" name="max_quantity" value="{{ old('max_quantity', $p->max_quantity ?? '') }}" placeholder="500" class="w-24 bg-white border rounded px-2 py-1 font-mono text-center">
                        </div>
                        <div class="flex items-center gap-2">
                            <label class="font-bold text-blue-950 text-start">{{ t('معامل الربح الخاص (%):') }}</label>
                            <input type="number" step="0.001" min="0" name="profit_factor" value="{{ old('profit_factor', $p->profit_factor ?? '0.000') }}" class="w-24 bg-white border rounded px-2 py-1 font-mono text-center">
                        </div>
                    </div>
                </div>

                <!-- Tab 2: Live Multi-Units (DB-backed, editable — ZERO mock rows) -->
                <div id="pcontentUnits" class="hidden p-4 space-y-3">
                    <div class="flex flex-wrap justify-between items-center gap-2">
                        <span class="font-bold text-xs text-[#1F2E4A]">{{ t('الوحدات المتعددة ومعاملات التحويل المحفوظة للصنف:') }}</span>
                        <button type="button" onclick="addProductUnitRow()" class="px-3 py-1 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded text-[11px] font-bold no-print">
                            + {{ t('إضافة وحدة إضافية') }}
                        </button>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-start text-xs">
                            <thead class="bg-gray-100 font-bold text-gray-700">
                                <tr>
                                    <th class="py-2 px-3">{{ t('اسم الوحدة') }}</th>
                                    <th class="py-2 px-3">{{ t('معامل التحويل للوحدة الصغرى') }}</th>
                                    <th class="py-2 px-3">{{ t('الباركود الخاص بالوحدة') }}</th>
                                    <th class="py-2 px-3">{{ t('سعر البيع لهذه الوحدة') }} ({{ $currency }})</th>
                                    <th class="py-2 px-3 text-center w-12 no-print">{{ t('حذف') }}</th>
                                </tr>
                            </thead>
                            <tbody id="productUnitsBody" class="divide-y font-mono">
                                @forelse(($productUnits ?? []) as $uIdx => $uRow)
                                    @if(!empty($uRow['is_base']))
                                        <tr class="bg-slate-50/70">
                                            <td class="py-2 px-3 font-sans font-bold text-[#1F2E4A]">{{ $uRow['name'] }} <span class="text-[10px] text-emerald-700">({{ t('الوحدة الأساسية') }})</span></td>
                                            <td class="py-2 px-3">1.000</td>
                                            <td class="py-2 px-3">{{ $uRow['barcode'] ?: '—' }}</td>
                                            <td class="py-2 px-3 font-bold">{{ number_format((float) $uRow['price'], 3) }} {{ $currency }}</td>
                                            <td class="py-2 px-3 text-center text-gray-400 no-print">—</td>
                                        </tr>
                                    @else
                                        <tr>
                                            <td class="py-1.5 px-2"><input type="text" name="units[{{ $uIdx }}][name]" value="{{ $uRow['name'] }}" class="w-full border rounded px-2 py-1 font-sans"></td>
                                            <td class="py-1.5 px-2"><input type="number" step="0.001" min="0.001" name="units[{{ $uIdx }}][factor]" value="{{ $uRow['factor'] }}" class="w-full border rounded px-2 py-1"></td>
                                            <td class="py-1.5 px-2"><input type="text" name="units[{{ $uIdx }}][barcode]" value="{{ $uRow['barcode'] }}" class="w-full border rounded px-2 py-1"></td>
                                            <td class="py-1.5 px-2"><input type="number" step="0.001" min="0" name="units[{{ $uIdx }}][price]" value="{{ number_format((float) $uRow['price'], 3, '.', '') }}" class="w-full border rounded px-2 py-1"></td>
                                            <td class="py-1.5 px-2 text-center no-print"><button type="button" onclick="this.closest('tr').remove()" class="text-rose-600 font-bold">&times;</button></td>
                                        </tr>
                                    @endif
                                @empty
                                    <tr id="emptyUnitsHint">
                                        <td colspan="5" class="py-4 text-center text-gray-400 font-sans">{{ t('لا توجد وحدات إضافية مسجلة بعد. سيتم اعتماد الوحدة الأساسية المدخلة في بطاقة الصنف، أو أضف وحدات تحويل جديدة.') }}</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Tab 3: Live Warehouse Availability (DB-backed — ZERO mock rows!) -->
                <div id="pcontentAvailability" class="hidden p-4 space-y-3">
                    <span class="font-bold text-xs text-[#1F2E4A] block">
                        {{ $isEdit ? t('الأرصدة الفعلية الحالية للصنف عبر المستودعات (من قاعدة البيانات):') : t('ملخص الأرصدة الفعلية في مستودعات المنشأة:') }}
                    </span>
                    <div class="overflow-x-auto">
                        <table class="w-full text-start text-xs">
                            <thead class="bg-gray-100 font-bold text-gray-700">
                                <tr>
                                    <th class="py-2 px-3">{{ t('اسم المستودع / الفرع') }}</th>
                                    <th class="py-2 px-3 text-center">{{ t('الرصيد الفعلي') }}</th>
                                    <th class="py-2 px-3 text-center">{{ t('محجوز لطلبيات') }}</th>
                                    <th class="py-2 px-3 text-center">{{ t('المتاح للبيع الفوري') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y font-mono">
                                @forelse(($warehouseAvailability ?? []) as $wa)
                                    <tr>
                                        <td class="py-2 px-3 font-sans font-bold text-gray-800">{{ $wa['warehouse'] }}</td>
                                        <td class="py-2 px-3 text-center text-emerald-700 font-bold">{{ number_format((float) $wa['actual'], 3) }}</td>
                                        <td class="py-2 px-3 text-center text-amber-600 font-bold">{{ number_format((float) $wa['reserved'], 3) }}</td>
                                        <td class="py-2 px-3 text-center text-blue-700 font-black">{{ number_format((float) $wa['available'], 3) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="py-5 text-center text-gray-400 font-sans">{{ t('لا توجد أرصدة مخزنية مسجلة في المستودعات حالياً.') }}</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Tab 4: Batch & Expiry Tracking -->
                <div id="pcontentExpiry" class="hidden p-4 space-y-3">
                    <span class="font-bold text-xs text-[#1F2E4A] block">{{ t('تتبع رقم التشغيلة وتاريخ الصلاحية (للصيدليات والمواد الغذائية):') }}</span>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 bg-gray-50/70 p-4 rounded-xl border border-gray-200">
                        <div>
                            <label class="block font-bold text-gray-700 mb-1 text-start">{{ t('رقم التشغيلة / الدفعة (Batch / Lot No)') }}</label>
                            <input type="text" name="batch_no" value="{{ old('batch_no', $p->batch_no ?? '') }}" placeholder="BCH-2026-001" class="w-full bg-white border border-gray-300 rounded px-3 py-1.5 font-mono">
                        </div>
                        <div>
                            <label class="block font-bold text-gray-700 mb-1 text-start">{{ t('تاريخ انتهاء الصلاحية (Expiry Date)') }}</label>
                            <input type="date" name="expiry_date" value="{{ old('expiry_date', $p->expiry_date ?? '') }}" class="w-full bg-white border border-gray-300 rounded px-3 py-1.5 font-mono">
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </form>

</div>

<script>
    let unitRowIdx = {{ count($productUnits ?? []) + 1 }};

    function addProductUnitRow() {
        const hint = document.getElementById('emptyUnitsHint');
        if (hint) hint.remove();
        const tbody = document.getElementById('productUnitsBody');
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td class="py-1.5 px-2"><input type="text" name="units[${unitRowIdx}][name]" placeholder="${@json(t('مثال: كرتونة'))}" required class="w-full border rounded px-2 py-1 font-sans"></td>
            <td class="py-1.5 px-2"><input type="number" step="0.001" min="0.001" name="units[${unitRowIdx}][factor]" value="12" required class="w-full border rounded px-2 py-1"></td>
            <td class="py-1.5 px-2"><input type="text" name="units[${unitRowIdx}][barcode]" placeholder="625..." class="w-full border rounded px-2 py-1"></td>
            <td class="py-1.5 px-2"><input type="number" step="0.001" min="0" name="units[${unitRowIdx}][price]" value="0.000" required class="w-full border rounded px-2 py-1"></td>
            <td class="py-1.5 px-2 text-center no-print"><button type="button" onclick="this.closest('tr').remove()" class="text-rose-600 font-bold">&times;</button></td>
        `;
        tbody.appendChild(tr);
        unitRowIdx++;
    }

    function switchProductTab(tab) {
        const tabs = ['general', 'units', 'availability', 'expiry'];
        tabs.forEach(t => {
            const btn = document.getElementById('ptab' + t.charAt(0).toUpperCase() + t.slice(1));
            const content = document.getElementById('pcontent' + t.charAt(0).toUpperCase() + t.slice(1));
            if (btn) {
                if (t === tab) {
                    btn.className = "py-2.5 px-4 border-b-2 border-[#1F2E4A] text-[#1F2E4A] whitespace-nowrap bg-white font-black";
                    if (content) content.classList.remove('hidden');
                } else {
                    btn.className = "py-2.5 px-4 border-b-2 border-transparent text-gray-600 hover:text-gray-900 whitespace-nowrap";
                    if (content) content.classList.add('hidden');
                }
            }
        });
    }
</script>
@endsection
