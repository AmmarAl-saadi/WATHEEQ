@extends('layouts.app')

@section('title', t('إدارة الأصناف والمخزون والمستودعات | وثيق ERP'))

@section('content')
@php
    $isEn = app()->getLocale() === 'en';
    $currency = $tenant->currency ?? 'JOD';
    $tenantLabel = ($isEn && !empty($tenant->name_en)) ? $tenant->name_en : ($tenant->name ?? t('وثيق ERP'));
    $defaultWh = $activeWarehouse ?? t('المستودع الرئيسي');
    $blankSvg = 'data:image/svg+xml;base64,' . base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"/>');
@endphp
<div class="space-y-6 min-w-0 max-w-full" dir="{{ $isEn ? 'ltr' : 'rtl' }}">
    <!-- Top Header & Action Controls -->
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 bg-white p-4 rounded-xl border border-gray-200 shadow-sm no-print">
        <div class="min-w-0">
            <h2 class="text-xl font-bold text-[#1F2E4A]">{{ t('إدارة بطاقات الأصناف وحركات المخزون') }}</h2>
            <p class="text-xs text-gray-500">{{ t('مراقبة الأرصدة المستودعية، الباركود، تكلفة الشراء وهوامش الربح') }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
            <button type="button" onclick="document.getElementById('newProductModal').classList.remove('hidden')" class="px-4 py-2 bg-[#1F2E4A] hover:bg-[#243b2a] text-white text-xs font-bold rounded-lg shadow transition inline-flex items-center gap-1.5 whitespace-nowrap">
                <i class="bi bi-plus-lg"></i> {{ t('تعريف صنف جديد') }}
            </button>
            <a href="{{ route('erp.products.editor') }}" class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-[#1F2E4A] text-xs font-bold rounded-lg border transition inline-flex items-center gap-1.5 whitespace-nowrap">
                <i class="bi bi-card-list"></i> {{ t('بطاقة الصنف التفصيلية') }}
            </a>
            <button type="button" onclick="document.getElementById('importProductsModal').classList.remove('hidden')" class="px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold rounded-lg shadow transition inline-flex items-center gap-1.5 whitespace-nowrap">
                <i class="bi bi-file-earmark-spreadsheet"></i> {{ t('استيراد Excel / CSV') }}
            </button>
            <button type="button" onclick="watheeqPrint('printableProductsList', 'a4')" class="px-3 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white text-xs font-bold rounded-lg shadow transition inline-flex items-center gap-1.5 whitespace-nowrap">
                <i class="bi bi-printer"></i> {{ t('كشف الجرد') }}
            </button>
        </div>
    </div>

    <!-- Inventory Summary Metric Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        @php
            $totalStockValue = $productStats['cost_value'];
            $totalSalesValue = $productStats['sale_value'];
            $lowStockCount = $productStats['low_stock'];
        @endphp
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <span class="text-xs font-semibold text-gray-500">{{ t('إجمالي عدد الأصناف المعرفة') }}</span>
            <h3 class="text-2xl font-black text-[#1F2E4A] mt-1">{{ $productStats['count'] }} <span class="text-xs font-bold text-gray-400">{{ t('صنف') }}</span></h3>
        </div>
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <span class="text-xs font-semibold text-gray-500">{{ t('قيمة المخزون بسعر التكلفة') }}</span>
            <h3 class="text-2xl font-black text-gray-800 mt-1">{{ number_format($totalStockValue, 3) }} <span class="text-xs font-bold text-[#1F2E4A]">{{ $currency }}</span></h3>
        </div>
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <span class="text-xs font-semibold text-gray-500">{{ t('القيمة التقديرية للبيع') }}</span>
            <h3 class="text-2xl font-black text-[#1F2E4A] mt-1">{{ number_format($totalSalesValue, 3) }} <span class="text-xs font-bold text-[#1F2E4A]">{{ $currency }}</span></h3>
        </div>
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <span class="text-xs font-semibold text-gray-500">{{ t('أصناف قاربت على النفاد') }}</span>
            <h3 class="text-2xl font-black text-amber-600 mt-1">{{ $lowStockCount }} <span class="text-xs font-bold text-gray-400">{{ t('بحاجة لطلب') }}</span></h3>
        </div>
    </div>

    <!-- Products Table View with Server-Side ?q= Search + Live Filter -->
    <div id="printableProductsList" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="p-4 border-b border-gray-100 flex flex-col sm:flex-row flex-wrap justify-between items-start sm:items-center gap-3 no-print">
            <form method="GET" action="{{ route('erp.products') }}" class="flex items-center gap-2 w-full sm:w-auto">
                <div class="relative flex-1 sm:w-80">
                    <input
                        type="text"
                        name="q"
                        id="searchProductTable"
                        value="{{ $q ?? request('q') }}"
                        placeholder="{{ t('بحث بالاسم، الكود، الباركود، أو العلامة التجارية...') }}"
                        oninput="filterProductTable()"
                        class="w-full text-xs p-2.5 border rounded-lg bg-gray-50 focus:outline-none focus:ring-1 focus:ring-[#1F2E4A]"
                    >
                </div>
                <button type="submit" class="px-3.5 py-2.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white text-xs font-bold rounded-lg transition inline-flex items-center gap-1 whitespace-nowrap">
                    <i class="bi bi-search"></i> {{ t('بحث') }}
                </button>
                @if(!empty($q))
                    <a href="{{ route('erp.products') }}" class="px-3 py-2.5 bg-gray-100 hover:bg-gray-200 text-gray-700 text-xs font-bold rounded-lg transition whitespace-nowrap">
                        {{ t('مسح') }}
                    </a>
                @endif
            </form>
            <div class="text-xs font-bold text-gray-500">
                {{ t('موقع التخزين النشط:') }} <span class="text-[#1F2E4A] font-extrabold">{{ $defaultWh }}</span>
            </div>
        </div>

        <div class="overflow-x-auto w-full max-w-full">
            <table class="w-full text-start text-xs" id="productTable">
                <thead class="bg-[#1F2E4A] text-white font-bold">
                    <tr>
                        <th class="py-3 px-4">{{ t('كود الصنف') }}</th>
                        <th class="py-3 px-4">{{ t('الباركود الدولي') }}</th>
                        <th class="py-3 px-4">{{ t('اسم وبيان الصنف') }}</th>
                        <th class="py-3 px-4">{{ t('القسم / التصنيف') }}</th>
                        <th class="py-3 px-4">{{ t('سعر الشراء (التكلفة)') }}</th>
                        <th class="py-3 px-4">{{ t('سعر البيع') }}</th>
                        <th class="py-3 px-4">{{ t('هامش الربح') }}</th>
                        <th class="py-3 px-4 text-center">{{ t('الرصيد المتبقي') }}</th>
                        <th class="py-3 px-4 text-center">{{ t('الحالة') }}</th>
                        <th class="py-3 px-4 text-center no-print">{{ t('رمز QR والملصق') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 font-medium">
                    @forelse($products as $p)
                    @php
                        $margin = $p->sale_price > 0 ? (($p->sale_price - $p->cost_price) / $p->sale_price) * 100 : 0;
                        $marginPrefix = $margin > 0 ? '+' : '';
                        $isLow = (float) $p->quantity <= (float) $p->min_quantity;
                        $displayName = ($isEn && !empty($p->name_en)) ? $p->name_en : $p->name;
                    @endphp
                    <tr class="hover:bg-gray-50 transition product-row">
                        <td class="py-3.5 px-4 font-mono font-bold text-[#1F2E4A]">{{ $p->code }}</td>
                        <td class="py-3.5 px-4 font-mono text-gray-500">{{ $p->barcode ?? '—' }}</td>
                        <td class="py-3.5 px-4 font-bold text-gray-800">
                            <div>{{ $displayName }}</div>
                            @if(!empty($p->brand) || !empty($p->expiry_date))
                                <div class="text-[10px] text-gray-500 font-normal mt-0.5 flex flex-wrap gap-1.5">
                                    @if(!empty($p->brand))
                                        <span class="px-1.5 py-0.2 bg-slate-100 rounded">{{ $p->brand }}</span>
                                    @endif
                                    @if(!empty($p->expiry_date))
                                        <span class="font-mono {{ $p->expiry_date < date('Y-m-d') ? 'text-rose-700 font-bold' : 'text-amber-700' }}">{{ t('صلاحية:') }} {{ $p->expiry_date }}</span>
                                    @endif
                                </div>
                            @endif
                        </td>
                        <td class="py-3.5 px-4">
                            <span class="px-2 py-0.5 rounded bg-gray-100 text-gray-700 text-[10px] font-bold">{{ $p->category }}</span>
                        </td>
                        <td class="py-3.5 px-4 font-mono text-gray-600">{{ number_format((float) $p->cost_price, 3) }} {{ $currency }}</td>
                        <td class="py-3.5 px-4 font-mono font-bold text-gray-900">{{ number_format((float) $p->sale_price, 3) }} {{ $currency }}</td>
                        <td class="py-3.5 px-4 font-mono font-bold {{ $margin >= 0 ? 'text-emerald-700' : 'text-rose-600' }}">{{ $marginPrefix }}{{ number_format($margin, 1) }}%</td>
                        <td class="py-3.5 px-4 text-center font-mono font-black text-sm {{ $isLow ? 'text-amber-600' : 'text-[#1F2E4A]' }}">
                            {{ rtrim(rtrim(number_format((float) $p->quantity, 3, '.', ''), '0'), '.') }} <span class="text-[10px] text-gray-500 font-normal">{{ $p->unit }}</span>
                        </td>
                        <td class="py-3.5 px-4 text-center">
                            @if($isLow)
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">{{ t('قارب على النفاد') }}</span>
                            @else
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">{{ t('متوفر') }}</span>
                            @endif
                        </td>
                        <td class="py-3.5 px-4 text-center no-print">
                            @php
                                $qrDataUri = 'data:image/svg+xml;base64,' . base64_encode(\App\Services\Security\TotpService::renderQrSvg((string) ($p->barcode ?? $p->code), 120));
                            @endphp
                            <button
                                type="button"
                                data-code="{{ $p->code }}"
                                data-name="{{ $displayName }}"
                                data-barcode="{{ $p->barcode ?? $p->code }}"
                                data-price="{{ number_format((float) $p->sale_price, 3) }} {{ $currency }}"
                                data-qr-uri="{{ $qrDataUri }}"
                                onclick="showProductQrModal(this.dataset.code, this.dataset.name, this.dataset.barcode, this.dataset.price, this.dataset.qrUri)"
                                class="px-2.5 py-1 bg-[#1F2E4A]/10 hover:bg-[#1F2E4A] text-[#1F2E4A] hover:text-white rounded text-[11px] font-bold border border-[#1F2E4A]/20 transition inline-flex items-center gap-1"
                            >
                                <i class="bi bi-upc-scan"></i> {{ t('عرض وطباعة الملصق') }}
                            </button>
                            <div class="mt-1.5 flex items-center justify-center gap-1">
                                <button
                                    type="button"
                                    data-id="{{ $p->id }}"
                                    data-name="{{ $p->name }}"
                                    data-name-en="{{ $p->name_en ?? '' }}"
                                    data-brand="{{ $p->brand ?? '' }}"
                                    data-barcode="{{ $p->barcode ?? '' }}"
                                    data-category="{{ $p->category ?? t('عام') }}"
                                    data-unit="{{ $p->unit ?? t('قطعة') }}"
                                    data-cost="{{ (float) $p->cost_price }}"
                                    data-sale="{{ (float) $p->sale_price }}"
                                    data-qty="{{ (float) $p->quantity }}"
                                    data-min-qty="{{ (float) ($p->min_quantity ?? 5) }}"
                                    data-tax-rate="{{ (float) ($p->tax_rate ?? ($tenant->tax_rate ?? 16)) }}"
                                    data-batch-no="{{ $p->batch_no ?? '' }}"
                                    data-expiry-date="{{ $p->expiry_date ?? '' }}"
                                    onclick="openEditProductModal(this)"
                                    class="px-2 py-1 bg-slate-100 hover:bg-slate-200 text-[#1F2E4A] rounded font-bold text-[10px] transition"
                                >{{ t('تعديل') }}</button>
                                <a href="{{ route('erp.products.editor', ['id' => $p->id]) }}" class="px-2 py-1 bg-blue-50 hover:bg-blue-100 text-blue-800 rounded font-bold text-[10px] transition" title="{{ t('فتح البطاقة الكاملة') }}">
                                    <i class="bi bi-sliders"></i>
                                </a>
                                <form method="POST" action="{{ route('erp.products.delete', $p->id) }}" class="inline m-0" onsubmit="return confirm(@js(t('هل أنت متأكد من حذف هذا الصنف؟')))">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="px-2 py-1 bg-rose-50 hover:bg-rose-100 text-rose-700 rounded font-bold text-[10px] transition">{{ t('حذف') }}</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="10" class="py-8 text-center text-gray-400">{{ t('لا توجد أصناف مطابقة للبحث.') }}</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-4 py-3 border-t border-gray-100 no-print">{{ $products->links() }}</div>
    </div>
</div>

<!-- Modal: New Product Form (with old(), step="0.001", batch_no, expiry_date, brand) -->
<div id="newProductModal" class="{{ $errors->any() && old('_modal') === 'new_product' ? '' : 'hidden' }} fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4 overflow-y-auto no-print">
    <div class="bg-white rounded-2xl max-w-xl w-full p-6 shadow-2xl space-y-4 my-8">
        <div class="flex justify-between items-center pb-3 border-b">
            <h3 class="text-base font-bold text-[#1F2E4A]">{{ t('إضافة بطاقة صنف جديدة للمستودع') }}</h3>
            <button type="button" onclick="document.getElementById('newProductModal').classList.add('hidden')" class="text-gray-400 text-xl font-bold">&times;</button>
        </div>

        <form action="{{ route('erp.products.store') }}" method="POST" class="space-y-3">
            @csrf
            <input type="hidden" name="_modal" value="new_product">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                <div>
                    <label class="block font-semibold mb-1">{{ t('اسم الصنف والبيان التجاري') }} *</label>
                    <input type="text" name="name" value="{{ old('name') }}" required placeholder="{{ t('مثال: طابعة ليزر HP LaserJet Pro') }}" class="w-full p-2.5 border rounded-lg bg-gray-50">
                </div>
                <div>
                    <label class="block font-semibold mb-1">Name (EN)</label>
                    <input type="text" name="name_en" value="{{ old('name_en') }}" placeholder="HP LaserJet Pro Printer" class="w-full p-2.5 border rounded-lg bg-gray-50">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3 text-xs">
                <div>
                    <label class="block font-semibold mb-1">{{ t('الباركود الدولي (Barcode)') }}</label>
                    <input type="text" name="barcode" value="{{ old('barcode') }}" placeholder="{{ t('اتركه فارغاً للتوليد التلقائي') }}" class="w-full p-2.5 border rounded-lg bg-gray-50 font-mono">
                </div>
                <div>
                    <label class="block font-semibold mb-1">{{ t('التصنيف / العائلة') }}</label>
                    <input type="text" name="category" value="{{ old('category', 'عام') }}" class="w-full p-2.5 border rounded-lg bg-gray-50">
                </div>
                <div>
                    <label class="block font-semibold mb-1">{{ t('العلامة التجارية') }}</label>
                    <input type="text" name="brand" value="{{ old('brand') }}" placeholder="{{ t('اختياري') }}" class="w-full p-2.5 border rounded-lg bg-gray-50">
                </div>
                <div>
                    <label class="block font-semibold mb-1">{{ t('وحدة القياس') }}</label>
                    <select name="unit" class="w-full p-2.5 border rounded-lg bg-gray-50">
                        <option value="قطعة" @selected(old('unit', 'قطعة') === 'قطعة')>{{ t('قطعة (Piece)') }}</option>
                        <option value="صندوق / كرتون" @selected(old('unit') === 'صندوق / كرتون')>{{ t('صندوق / كرتون (Box)') }}</option>
                        <option value="كيلوجرام" @selected(old('unit') === 'كيلوجرام')>{{ t('كيلوجرام (KG)') }}</option>
                        <option value="متر" @selected(old('unit') === 'متر')>{{ t('متر (Meter)') }}</option>
                    </select>
                </div>
                <div>
                    <label class="block font-semibold mb-1">{{ t('المستودع / الفرع') }}</label>
                    <input type="text" name="warehouse" value="{{ old('warehouse', $defaultWh) }}" class="w-full p-2.5 border rounded-lg bg-gray-50">
                </div>
                <div>
                    <label class="block font-semibold mb-1">{{ t('نسبة الضريبة (%)') }}</label>
                    <input type="number" step="0.01" min="0" max="100" name="tax_rate" value="{{ old('tax_rate', $tenant->tax_rate ?? 16) }}" class="w-full p-2.5 border rounded-lg bg-gray-50 font-mono">
                </div>
                <div>
                    <label class="block font-semibold mb-1">{{ t('سعر التكلفة (شراء)') }}</label>
                    <input type="number" step="0.001" min="0" name="cost_price" required value="{{ old('cost_price', '0.000') }}" class="w-full p-2.5 border rounded-lg bg-gray-50 font-mono">
                </div>
                <div>
                    <label class="block font-semibold mb-1">{{ t('سعر البيع') }}</label>
                    <input type="number" step="0.001" min="0" name="sale_price" required value="{{ old('sale_price', '0.000') }}" class="w-full p-2.5 border rounded-lg bg-gray-50 font-mono font-bold text-[#1F2E4A]">
                </div>
                <div>
                    <label class="block font-semibold mb-1">{{ t('الرصيد الافتتاحي في المخزن') }}</label>
                    <input type="number" step="0.001" min="0" name="quantity" value="{{ old('quantity', '0') }}" class="w-full p-2.5 border rounded-lg bg-gray-50 font-mono">
                </div>
                <div>
                    <label class="block font-semibold mb-1">{{ t('حد الطلب الأدنى للتنبيه') }}</label>
                    <input type="number" step="0.001" min="0" name="min_quantity" value="{{ old('min_quantity', '5') }}" class="w-full p-2.5 border rounded-lg bg-gray-50 font-mono">
                </div>
                <div>
                    <label class="block font-semibold mb-1">{{ t('رقم التشغيلة (Batch)') }}</label>
                    <input type="text" name="batch_no" value="{{ old('batch_no') }}" placeholder="BCH-..." class="w-full p-2.5 border rounded-lg bg-gray-50 font-mono">
                </div>
                <div>
                    <label class="block font-semibold mb-1">{{ t('تاريخ الصلاحية (Expiry)') }}</label>
                    <input type="date" name="expiry_date" value="{{ old('expiry_date') }}" class="w-full p-2.5 border rounded-lg bg-gray-50 font-mono">
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-3 border-t">
                <button type="button" onclick="document.getElementById('newProductModal').classList.add('hidden')" class="px-4 py-2 text-xs font-bold text-gray-500 bg-gray-100 rounded-lg">{{ t('إلغاء') }}</button>
                <button type="submit" class="px-6 py-2 text-xs font-bold text-white bg-[#1F2E4A] rounded-lg shadow">{{ t('حفظ الصنف في قاعدة البيانات') }}</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Product 1D Code128 Barcode + 2D QR Shelf Label (65mm Compact 1-Page — QA-086, QA-010, QA-118) -->
<div id="productQrModal" class="hidden fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4 no-print">
    <div class="bg-white rounded-2xl max-w-sm w-full p-5 space-y-3 shadow-2xl text-center" dir="{{ $isEn ? 'ltr' : 'rtl' }}">
        <div class="flex justify-between items-center border-b pb-2.5">
            <h4 class="font-bold text-sm text-[#1F2E4A]">{{ t('ملصق الباركود (Code128 / QR) للصنف') }}</h4>
            <button type="button" onclick="document.getElementById('productQrModal').classList.add('hidden')" class="text-gray-500 hover:text-gray-700 font-bold text-xs">{{ t('[إغلاق]') }}</button>
        </div>

        <!-- Label Format & Copies Controls -->
        <div class="flex flex-wrap items-center justify-between gap-2 bg-slate-50 p-2 rounded-lg border text-[11px]">
            <div class="inline-flex rounded-lg border border-gray-300 overflow-hidden bg-white font-bold">
                <button type="button" id="lblModeBarcode" onclick="setLabelMode('code128')" class="px-2.5 py-1 bg-[#1F2E4A] text-white">Code128 (1D)</button>
                <button type="button" id="lblModeQr" onclick="setLabelMode('qr')" class="px-2.5 py-1 text-gray-700 hover:bg-gray-100">QR (2D)</button>
                <button type="button" id="lblModeBoth" onclick="setLabelMode('both')" class="px-2.5 py-1 text-gray-700 hover:bg-gray-100">{{ t('كلاهما') }}</button>
            </div>
            <div class="flex items-center gap-1 font-bold text-gray-700">
                <label for="labelCopiesInput">{{ t('النسخ:') }}</label>
                <input type="number" id="labelCopiesInput" min="1" max="20" value="1" class="w-12 border rounded px-1.5 py-0.5 text-center font-mono bg-white">
            </div>
        </div>

        <!-- Compact 65mm Single-Page Printable Sticker Container -->
        <div id="printableLabelCard" class="p-2.5 border-2 border-dashed border-gray-300 rounded-xl bg-white space-y-1 text-center">
            <div class="text-[10px] font-bold text-gray-600 truncate">{{ $tenantLabel }}</div>
            <div id="modalItemName" class="font-bold text-xs text-gray-900 leading-tight line-clamp-2"></div>
            <div id="modalCode128Wrap" class="flex justify-center py-0.5">
                <div id="modalCode128Svg" class="w-full max-w-[200px] mx-auto"></div>
            </div>
            <div id="modalQrWrap" class="hidden flex justify-center py-0.5">
                <img id="modalQrImg" src="{{ $blankSvg }}" alt="QR" class="w-[76px] h-[76px] border border-gray-200 p-0.5 rounded bg-white">
            </div>
            <div class="flex justify-center items-center gap-2 text-[10px] font-mono text-gray-700">
                <span id="modalItemCode" class="font-bold"></span>
                <span id="modalItemBarcode" class="text-gray-500"></span>
            </div>
            <div id="modalItemPrice" class="font-mono font-black text-sm text-[#1F2E4A] pt-1 border-t border-gray-200"></div>
        </div>

        <!-- Hidden Batch Container Used When Copies > 1 -->
        <div id="printableLabelBatch" class="hidden"></div>

        <div class="flex gap-2 pt-1">
            <button type="button" onclick="printThermalLabel()" class="flex-1 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-lg text-xs font-bold transition shadow-sm inline-flex items-center justify-center gap-1.5">
                <i class="bi bi-printer"></i> {{ t('طباعة الملصق (65mm)') }}
            </button>
            <button type="button" onclick="document.getElementById('productQrModal').classList.add('hidden')" class="px-3 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg text-xs font-bold transition">
                {{ t('إلغاء') }}
            </button>
        </div>
    </div>
</div>

<script>
    // Pure-JS 100% Offline Code 128B 1D SVG Barcode Renderer (QA-086)
    const CODE128_PATTERNS = [
        '212222','222122','222221','121223','121322','131222','122213','122312','132212','221213',
        '221312','231212','112232','122132','122231','113222','123122','123221','223211','221132',
        '221231','213212','223112','312131','311222','321122','321221','312212','322112','322211',
        '212123','212321','232121','111323','131123','131321','112313','132113','132311','211313',
        '231113','231311','112133','112331','132131','113123','113321','133121','313121','211331',
        '231131','213113','213311','213131','311123','311321','331121','312113','312311','332111',
        '314111','221411','431111','111224','111422','121124','121421','141122','141221','112214',
        '112412','122114','122411','142112','142211','241211','221114','413111','241112','134111',
        '111242','121142','121241','114212','124112','124211','411212','421112','421211','212141',
        '214121','412121','111143','111341','131141','114113','114311','411113','411311','113141',
        '114131','311141','411131','211412','211214','211232','2331112'
    ];

    function renderCode128Svg(rawText) {
        const clean = String(rawText || '0000').replace(/[^\x20-\x7E]/g, '').trim() || '0000';
        const codes = [104]; // Start Code B
        let checksum = 104;
        for (let i = 0; i < clean.length; i++) {
            const v = clean.charCodeAt(i) - 32;
            codes.push(v);
            checksum += v * (i + 1);
        }
        codes.push(checksum % 103);
        codes.push(106); // Stop pattern

        let bits = '';
        codes.forEach(c => {
            const pat = CODE128_PATTERNS[c] || '';
            for (let i = 0; i < pat.length; i++) {
                bits += (i % 2 === 0 ? '1' : '0').repeat(parseInt(pat[i], 10));
            }
        });

        const quiet = 10;
        const totalW = bits.length + (quiet * 2);
        const h = 42;
        let rects = '';
        let x = quiet;
        let run = 0;
        for (let i = 0; i <= bits.length; i++) {
            if (bits[i] === '1') {
                run++;
            } else {
                if (run > 0) {
                    rects += `<rect x="${x}" y="2" width="${run}" height="${h}" fill="#000"/>`;
                    x += run;
                    run = 0;
                }
                x++;
            }
        }
        return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${totalW} ${h + 4}" width="100%" height="44" preserveAspectRatio="none" aria-label="Code128">${rects}</svg>`;
    }

    let currentLabelMode = 'code128';

    function setLabelMode(mode) {
        currentLabelMode = mode;
        const bcWrap = document.getElementById('modalCode128Wrap');
        const qrWrap = document.getElementById('modalQrWrap');
        const map = { code128: 'lblModeBarcode', qr: 'lblModeQr', both: 'lblModeBoth' };
        Object.keys(map).forEach(k => {
            const b = document.getElementById(map[k]);
            if (b) {
                b.className = k === mode
                    ? 'px-2.5 py-1 bg-[#1F2E4A] text-white'
                    : 'px-2.5 py-1 text-gray-700 hover:bg-gray-100';
            }
        });
        if (bcWrap) bcWrap.classList.toggle('hidden', mode === 'qr');
        if (qrWrap) qrWrap.classList.toggle('hidden', mode === 'code128');
    }

    function filterProductTable() {
        const query = document.getElementById('searchProductTable').value.toLowerCase();
        const rows = document.querySelectorAll('.product-row');
        rows.forEach(r => {
            const text = r.innerText.toLowerCase();
            r.style.display = text.includes(query) ? '' : 'none';
        });
    }

    function showProductQrModal(code, name, barcode, price, qrUri) {
        document.getElementById('modalItemName').innerText = name;
        document.getElementById('modalItemCode').innerText = code;
        document.getElementById('modalItemBarcode').innerText = (barcode && barcode !== code) ? barcode : '';
        document.getElementById('modalItemPrice').innerText = price;

        const svgHost = document.getElementById('modalCode128Svg');
        if (svgHost) {
            svgHost.innerHTML = renderCode128Svg(barcode || code);
        }
        if (qrUri) {
            document.getElementById('modalQrImg').src = qrUri;
        }
        setLabelMode(currentLabelMode);
        document.getElementById('productQrModal').classList.remove('hidden');
    }

    function printThermalLabel() {
        const copiesInput = document.getElementById('labelCopiesInput');
        const copies = Math.max(1, Math.min(20, parseInt(copiesInput ? copiesInput.value : '1', 10) || 1));
        if (copies === 1) {
            watheeqPrint('printableLabelCard', 'label');
            return;
        }
        const batch = document.getElementById('printableLabelBatch');
        const tpl = document.getElementById('printableLabelCard').outerHTML;
        batch.innerHTML = '';
        for (let i = 0; i < copies; i++) {
            const wrap = document.createElement('div');
            wrap.style.pageBreakAfter = i < copies - 1 ? 'always' : 'auto';
            wrap.style.breakAfter = i < copies - 1 ? 'page' : 'auto';
            wrap.innerHTML = tpl;
            batch.appendChild(wrap);
        }
        batch.classList.remove('hidden');
        watheeqPrint('printableLabelBatch', 'label');
        setTimeout(() => {
            batch.classList.add('hidden');
            batch.innerHTML = '';
        }, 1200);
    }

    function downloadSampleProductsCsv() {
        const sampleRow = [
            'WTR-01',
            '6297001545164',
            @json(t('مياه معدنية')),
            @json(t('مشروبات')),
            @json(t('حبة')),
            '0.100',
            '0.250',
            '100',
            '10'
        ].join(',');
        const csv = "\uFEFFcode,barcode,name,category,unit,cost_price,sale_price,quantity,min_quantity\n" + sampleRow + "\n";
        const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = 'watheeq_products_template.csv';
        a.click();
    }

    function openEditProductModal(btnOrId, name, barcode, category, unit, cost, sale, qty, minQty) {
        let id = btnOrId;
        let nameEn = '', brand = '', taxRate = '', batchNo = '', expiryDate = '';
        if (btnOrId && typeof btnOrId === 'object' && btnOrId.dataset) {
            const d = btnOrId.dataset;
            id = d.id;
            name = d.name || '';
            nameEn = d.nameEn || '';
            brand = d.brand || '';
            barcode = d.barcode || '';
            category = d.category || '';
            unit = d.unit || '';
            cost = d.cost || 0;
            sale = d.sale || 0;
            qty = d.qty || 0;
            minQty = d.minQty || 5;
            taxRate = d.taxRate || '';
            batchNo = d.batchNo || '';
            expiryDate = d.expiryDate || '';
        }
        document.getElementById('editProductForm').action = '/products/' + id;
        document.getElementById('editProdName').value = name;
        document.getElementById('editProdNameEn').value = nameEn;
        document.getElementById('editProdBrand').value = brand;
        document.getElementById('editProdBarcode').value = barcode;
        document.getElementById('editProdCategory').value = category;
        document.getElementById('editProdUnit').value = unit;
        document.getElementById('editProdCost').value = cost;
        document.getElementById('editProdSale').value = sale;
        document.getElementById('editProdQty').value = qty;
        document.getElementById('editProdMinQty').value = minQty;
        document.getElementById('editProdTaxRate').value = taxRate;
        document.getElementById('editProdBatchNo').value = batchNo;
        document.getElementById('editProdExpiryDate').value = expiryDate;
        document.getElementById('editProductModal').classList.remove('hidden');
    }
</script>

<!-- Modal: Edit Product -->
<div id="editProductModal" class="hidden fixed inset-0 bg-black/50 backdrop-blur-sm z-50 flex items-center justify-center p-4 overflow-y-auto no-print">
    <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl space-y-4 my-8">
        <div class="flex justify-between items-center border-b pb-3">
            <h3 class="font-bold text-[#1F2E4A]">{{ t('تعديل بيانات الصنف') }}</h3>
            <button type="button" onclick="document.getElementById('editProductModal').classList.add('hidden')" class="text-gray-400 hover:text-gray-600 text-xl font-bold">&times;</button>
        </div>
        <form id="editProductForm" method="POST" action="" class="space-y-3 text-xs">
            @csrf
            @method('PUT')
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('اسم الصنف') }}</label>
                    <input type="text" name="name" id="editProdName" required class="w-full border rounded-lg p-2 font-bold">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">Name (EN)</label>
                    <input type="text" name="name_en" id="editProdNameEn" class="w-full border rounded-lg p-2">
                </div>
            </div>
            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('الباركود الدولي (Barcode)') }}</label>
                    <input type="text" name="barcode" id="editProdBarcode" class="w-full border rounded-lg p-2 font-mono">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('التصنيف / العائلة') }}</label>
                    <input type="text" name="category" id="editProdCategory" class="w-full border rounded-lg p-2">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('العلامة التجارية') }}</label>
                    <input type="text" name="brand" id="editProdBrand" class="w-full border rounded-lg p-2">
                </div>
            </div>
            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('سعر التكلفة (شراء)') }}</label>
                    <input type="number" step="0.001" min="0" name="cost_price" id="editProdCost" required class="w-full border rounded-lg p-2 font-mono">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('سعر البيع') }}</label>
                    <input type="number" step="0.001" min="0" name="sale_price" id="editProdSale" required class="w-full border rounded-lg p-2 font-mono font-bold">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('الضريبة (%)') }}</label>
                    <input type="number" step="0.01" min="0" max="100" name="tax_rate" id="editProdTaxRate" class="w-full border rounded-lg p-2 font-mono">
                </div>
            </div>
            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('وحدة القياس') }}</label>
                    <input type="text" name="unit" id="editProdUnit" class="w-full border rounded-lg p-2">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('الرصيد المتبقي') }}</label>
                    <input type="number" step="0.001" min="0" name="quantity" id="editProdQty" required class="w-full border rounded-lg p-2 font-mono">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('حد الطلب الأدنى') }}</label>
                    <input type="number" step="0.001" min="0" name="min_quantity" id="editProdMinQty" class="w-full border rounded-lg p-2 font-mono">
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('رقم التشغيلة (Batch)') }}</label>
                    <input type="text" name="batch_no" id="editProdBatchNo" class="w-full border rounded-lg p-2 font-mono">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('تاريخ الصلاحية (Expiry)') }}</label>
                    <input type="date" name="expiry_date" id="editProdExpiryDate" class="w-full border rounded-lg p-2 font-mono">
                </div>
            </div>
            <div class="pt-3 border-t flex justify-end gap-2">
                <button type="button" onclick="document.getElementById('editProductModal').classList.add('hidden')" class="px-4 py-2 border rounded-xl font-bold">{{ t('إلغاء') }}</button>
                <button type="submit" class="px-5 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-xl font-bold">{{ t('حفظ التعديلات') }}</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Bulk Import Products (Excel / CSV) -->
<div id="importProductsModal" class="hidden fixed inset-0 bg-black/50 backdrop-blur-sm z-50 flex items-center justify-center p-4 no-print">
    <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4">
        <div class="flex justify-between items-center border-b pb-3">
            <h3 class="font-bold text-[#1F2E4A]">{{ t('استيراد الأصناف من ملف Excel / CSV') }}</h3>
            <button type="button" onclick="document.getElementById('importProductsModal').classList.add('hidden')" class="text-gray-400 hover:text-gray-600 text-xl font-bold">&times;</button>
        </div>
        <form method="POST" action="{{ route('erp.products.import') }}" enctype="multipart/form-data" class="space-y-3 text-xs">
            @csrf
            <div class="bg-slate-50 border border-slate-200 rounded-xl p-3 text-[11px] text-slate-700 space-y-1">
                <div class="font-bold">{{ t('ترتيب الأعمدة المدعومة:') }}</div>
                <div class="font-mono text-[10px]">code, barcode, name, category, unit, cost_price, sale_price, quantity, min_quantity</div>
                <button type="button" onclick="downloadSampleProductsCsv()" class="mt-1 inline-block text-emerald-700 underline font-bold">{{ t('تحميل نموذج CSV جاهز') }}</button>
            </div>
            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('اختر ملف (.xlsx أو .csv)') }}</label>
                <input type="file" name="file" accept=".xlsx,.csv,.txt" required class="w-full border rounded-lg p-2 bg-white">
            </div>
            <div class="pt-3 border-t flex justify-end gap-2">
                <button type="button" onclick="document.getElementById('importProductsModal').classList.add('hidden')" class="px-4 py-2 border rounded-xl font-bold">{{ t('إلغاء') }}</button>
                <button type="submit" class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl font-bold">{{ t('بدء الاستيراد') }}</button>
            </div>
        </form>
    </div>
</div>
@endsection
