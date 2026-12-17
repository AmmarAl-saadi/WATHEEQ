@extends('layouts.app')

@section('title', 'إدارة الأصناف والمخزون والمستودعات | وثيق ERP')

@section('content')
<div class="space-y-6 min-w-0 max-w-full" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
    <!-- Top Header & Action Controls -->
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 bg-white p-4 rounded-xl border border-gray-200 shadow-sm no-print">
        <div class="min-w-0">
            <h2 class="text-xl font-bold text-[#1F2E4A]">{{ t('إدارة بطاقات الأصناف وحركات المخزون') }}</h2>
            <p class="text-xs text-gray-500">{{ t('مراقبة الأرصدة المستودعية، الباركود، تكلفة الشراء وهوامش الربح') }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
            <button onclick="document.getElementById('newProductModal').classList.remove('hidden')" class="px-4 py-2 bg-[#1F2E4A] hover:bg-[#243b2a] text-white text-xs font-bold rounded-lg shadow transition flex items-center gap-1.5 whitespace-nowrap">
                <span>+</span> {{ t('تعريف صنف جديد') }}
            </button>
            <button type="button" onclick="document.getElementById('importProductsModal').classList.remove('hidden')" class="px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold rounded-lg shadow transition flex items-center gap-1.5 whitespace-nowrap">
                <span>📥</span> {{ t('استيراد Excel / CSV') }}
            </button>
            <button onclick="window.print()" class="px-3 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white text-xs font-bold rounded-lg shadow transition flex items-center gap-1">
                <span></span> {{ t('كشف الجرد') }}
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
            <h3 class="text-2xl font-black text-gray-800 mt-1">{{ number_format($totalStockValue, 3) }} <span class="text-xs font-bold text-[#1F2E4A]">{{ $tenant->currency }}</span></h3>
        </div>
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <span class="text-xs font-semibold text-gray-500">{{ t('القيمة التقديرية للبيع') }}</span>
            <h3 class="text-2xl font-black text-[#1F2E4A] mt-1">{{ number_format($totalSalesValue, 3) }} <span class="text-xs font-bold text-[#1F2E4A]">{{ $tenant->currency }}</span></h3>
        </div>
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <span class="text-xs font-semibold text-gray-500">{{ t('أصناف قاربت على النفاد') }}</span>
            <h3 class="text-2xl font-black text-amber-600 mt-1">{{ $lowStockCount }} <span class="text-xs font-bold text-gray-400">{{ t('بحاجة لطلب') }}</span></h3>
        </div>
    </div>

    <!-- Products Table View with Filtering -->
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="p-4 border-b border-gray-100 flex flex-col sm:flex-row flex-wrap justify-between items-start sm:items-center gap-3 no-print">
            <input 
                type="text" 
                id="searchProductTable" 
                placeholder="{{ t('بحث سريع بالاسم، الكود، أو الباركود...') }}" 
                oninput="filterProductTable()" 
                class="w-full sm:w-80 text-xs p-2.5 border rounded-lg bg-gray-50 focus:outline-none focus:ring-1 focus:ring-[#1F2E4A]"
            >
            <div class="text-xs font-bold text-gray-500">
                {{ t('موقع التخزين النشط:') }} <span class="text-[#1F2E4A] font-extrabold">{{ t('المستودع الرئيسي (فرع عمان)') }}</span>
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
                        <th class="py-3 px-4 text-center">{{ t('رمز QR والملصق') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 font-medium">
                    @foreach($products as $p)
                    @php
                        $margin = $p->sale_price > 0 ? (($p->sale_price - $p->cost_price) / $p->sale_price) * 100 : 0;
                        $isLow = $p->quantity <= $p->min_quantity;
                    @endphp
                    <tr class="hover:bg-gray-50 transition product-row">
                        <td class="py-3.5 px-4 font-mono font-bold text-[#1F2E4A]">{{ $p->code }}</td>
                        <td class="py-3.5 px-4 font-mono text-gray-500">{{ $p->barcode ?? '—' }}</td>
                        <td class="py-3.5 px-4 font-bold text-gray-800">{{ $p->name }}</td>
                        <td class="py-3.5 px-4">
                            <span class="px-2 py-0.5 rounded bg-gray-100 text-gray-700 text-[10px] font-bold">{{ $p->category }}</span>
                        </td>
                        <td class="py-3.5 px-4 font-mono text-gray-600">{{ number_format($p->cost_price, 3) }} {{ $tenant->currency }}</td>
                        <td class="py-3.5 px-4 font-mono font-bold text-gray-900">{{ number_format($p->sale_price, 3) }} {{ $tenant->currency }}</td>
                        <td class="py-3.5 px-4 font-mono text-emerald-700 font-bold">+{{ number_format($margin, 1) }}%</td>
                        <td class="py-3.5 px-4 text-center font-mono font-black text-sm {{ $isLow ? 'text-amber-600' : 'text-[#1F2E4A]' }}">
                            {{ $p->quantity }} <span class="text-[10px] text-gray-500 font-normal">{{ $p->unit }}</span>
                        </td>
                        <td class="py-3.5 px-4 text-center">
                            @if($isLow)
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">{{ t('قارب على النفاد') }}</span>
                            @else
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">{{ t('متوفر') }}</span>
                            @endif
                        </td>
                        <td class="py-3.5 px-4 text-center">
                            @php
                                $qrDataUri = 'data:image/svg+xml;base64,' . base64_encode(\App\Services\Security\TotpService::renderQrSvg((string) ($p->barcode ?? $p->code), 180));
                            @endphp
                            <button 
                                type="button" 
                                data-code="{{ $p->code }}"
                                data-name="{{ $p->name }}"
                                data-barcode="{{ $p->barcode ?? $p->code }}"
                                data-price="{{ number_format($p->sale_price, 3) }} {{ $tenant->currency }}"
                                data-qr-uri="{{ $qrDataUri }}"
                                onclick="showProductQrModal(this.dataset.code, this.dataset.name, this.dataset.barcode, this.dataset.price, this.dataset.qrUri)" 
                                class="px-2.5 py-1 bg-[#1F2E4A]/10 hover:bg-[#1F2E4A] text-[#1F2E4A] hover:text-white rounded text-[11px] font-bold border border-[#1F2E4A]/20 transition"
                            >
                                {{ t('عرض وطباعة الملصق') }}
                            </button>
                            <div class="mt-1.5 flex items-center justify-center gap-1">
                                <button
                                    type="button"
                                    data-id="{{ $p->id }}"
                                    data-name="{{ $p->name }}"
                                    data-barcode="{{ $p->barcode ?? '' }}"
                                    data-category="{{ $p->category ?? t('عام') }}"
                                    data-unit="{{ $p->unit ?? t('قطعة') }}"
                                    data-cost="{{ (float) $p->cost_price }}"
                                    data-sale="{{ (float) $p->sale_price }}"
                                    data-qty="{{ (float) $p->quantity }}"
                                    data-min-qty="{{ (float) ($p->min_quantity ?? 5) }}"
                                    onclick="openEditProductModal(this)"
                                    class="px-2 py-1 bg-slate-100 hover:bg-slate-200 text-[#1F2E4A] rounded font-bold text-[10px] transition"
                                >{{ t('تعديل') }}</button>
                                <form method="POST" action="{{ route('erp.products.delete', $p->id) }}" class="inline m-0" onsubmit="return confirm(@js(t('هل أنت متأكد من حذف هذا الصنف؟')))">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="px-2 py-1 bg-rose-50 hover:bg-rose-100 text-rose-700 rounded font-bold text-[10px] transition">{{ t('حذف') }}</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="px-4 py-3 border-t border-gray-100 no-print">{{ $products->links() }}</div>
    </div>
</div>

<!-- Modal: New Product Form -->
<div id="newProductModal" class="hidden fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-2xl max-w-xl w-full p-6 shadow-2xl space-y-4 my-8">
        <div class="flex justify-between items-center pb-3 border-b">
            <h3 class="text-base font-bold text-[#1F2E4A]">{{ t('إضافة بطاقة صنف جديدة للمستودع') }}</h3>
            <button onclick="document.getElementById('newProductModal').classList.add('hidden')" class="text-gray-400 text-xl font-bold">&times;</button>
        </div>

        <form action="{{ route('erp.products.store') }}" method="POST" class="space-y-3">
            @csrf
            <div>
                <label class="block text-xs font-semibold mb-1">{{ t('اسم الصنف والبيان التجاري') }}</label>
                <input type="text" name="name" required placeholder="{{ t('مثال: طابعة ليزر HP LaserJet Pro') }}" class="w-full text-xs p-2.5 border rounded-lg bg-gray-50">
            </div>

            <div class="grid grid-cols-2 gap-3 text-xs">
                <div>
                    <label class="block font-semibold mb-1">{{ t('الباركود الدولي (Barcode)') }}</label>
                    <input type="text" name="barcode" placeholder="{{ t('اتركه فارغاً للتوليد التلقائي') }}" class="w-full p-2.5 border rounded-lg bg-gray-50 font-mono">
                </div>
                <div>
                    <label class="block font-semibold mb-1">{{ t('التصنيف / العائلة') }}</label>
                    <input type="text" name="category" value="عام" class="w-full p-2.5 border rounded-lg bg-gray-50">
                </div>
                <div>
                    <label class="block font-semibold mb-1">{{ t('وحدة القياس') }}</label>
                    <select name="unit" class="w-full p-2.5 border rounded-lg bg-gray-50">
                        <option value="قطعة">{{ t('قطعة (Piece)') }}</option>
                        <option value="صندوق / كرتون">{{ t('صندوق / كرتون (Box)') }}</option>
                        <option value="كيلوجرام">{{ t('كيلوجرام (KG)') }}</option>
                        <option value="متر">{{ t('متر (Meter)') }}</option>
                    </select>
                </div>
                <div>
                    <label class="block font-semibold mb-1">{{ t('المستودع / الفرع') }}</label>
                    <input type="text" name="warehouse" value="المستودع الرئيسي" class="w-full p-2.5 border rounded-lg bg-gray-50">
                </div>
                <div>
                    <label class="block font-semibold mb-1">{{ t('سعر التكلفة (شراء)') }}</label>
                    <input type="number" step="0.001" name="cost_price" required value="0.00" class="w-full p-2.5 border rounded-lg bg-gray-50 font-mono">
                </div>
                <div>
                    <label class="block font-semibold mb-1">{{ t('سعر البيع') }}</label>
                    <input type="number" step="0.001" name="sale_price" required value="0.00" class="w-full p-2.5 border rounded-lg bg-gray-50 font-mono font-bold text-[#1F2E4A]">
                </div>
                <div>
                    <label class="block font-semibold mb-1">{{ t('الرصيد الافتتاحي في المخزن') }}</label>
                    <input type="number" name="quantity" value="10" class="w-full p-2.5 border rounded-lg bg-gray-50 font-mono">
                </div>
                <div>
                    <label class="block font-semibold mb-1">{{ t('حد الطلب الأدنى للتنبيه') }}</label>
                    <input type="number" name="min_quantity" value="5" class="w-full p-2.5 border rounded-lg bg-gray-50 font-mono">
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-3 border-t">
                <button type="button" onclick="document.getElementById('newProductModal').classList.add('hidden')" class="px-4 py-2 text-xs font-bold text-gray-500 bg-gray-100 rounded-lg">{{ t('إلغاء') }}</button>
                <button type="submit" class="px-6 py-2 text-xs font-bold text-white bg-[#1F2E4A] rounded-lg shadow">{{ t('حفظ الصنف في قاعدة البيانات') }}</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Product QR & Barcode Label Viewer -->
<div id="productQrModal" class="hidden fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4 no-print">
    <div class="bg-white rounded-2xl max-w-sm w-full p-6 space-y-4 shadow-2xl text-center" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
        <div class="flex justify-between items-center border-b pb-3">
            <h4 class="font-bold text-sm text-[#1F2E4A]">{{ t('ملصق الباركود ورمز الـ QR للصنف') }}</h4>
            <button type="button" onclick="document.getElementById('productQrModal').classList.add('hidden')" class="text-gray-500 hover:text-gray-700 font-bold text-xs">{{ t('[إغلاق]') }}</button>
        </div>

        <!-- The Printable Sticker Area -->
        <div id="printableLabelCard" class="p-4 border-2 border-dashed border-gray-300 rounded-xl bg-white space-y-2">
            <div class="text-[11px] font-bold text-gray-500">{{ $tenant->name ?? t('وثيق ERP') }}</div>
            <div id="modalItemName" class="font-bold text-sm text-gray-900 leading-snug"></div>
            <div class="flex justify-center py-2">
                <img id="modalQrImg" src="" alt="QR" class="w-36 h-36 border border-gray-200 p-1.5 rounded-lg bg-white shadow-sm">
            </div>
            <div id="modalItemCode" class="font-mono font-bold text-xs text-gray-700"></div>
            <div id="modalItemBarcode" class="font-mono text-[11px] text-gray-500 tracking-wider"></div>
            <div id="modalItemPrice" class="font-mono font-black text-base text-[#1F2E4A] pt-1 border-t border-gray-200"></div>
        </div>

        <div class="flex gap-2 pt-2">
            <button type="button" onclick="printThermalLabel()" class="flex-1 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-lg text-xs font-bold transition shadow-sm">
                {{ t('طباعة الملصق (Label Print)') }}
            </button>
            <button type="button" onclick="document.getElementById('productQrModal').classList.add('hidden')" class="px-3 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg text-xs font-bold transition">
                {{ t('إلغاء') }}
            </button>
        </div>
    </div>
</div>

<script>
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
        document.getElementById('modalItemCode').innerText = @json(t('كود: ')) + code;
        document.getElementById('modalItemBarcode').innerText = barcode ? (@json(t('باركود: ')) + barcode) : '';
        document.getElementById('modalItemPrice').innerText = price;
        
        if (qrUri) {
            document.getElementById('modalQrImg').src = qrUri;
        }
        document.getElementById('productQrModal').classList.remove('hidden');
    }

    function printThermalLabel() {
        watheeqPrint('printableLabelCard', 'label');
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
        if (btnOrId && typeof btnOrId === 'object' && btnOrId.dataset) {
            const d = btnOrId.dataset;
            id = d.id;
            name = d.name || '';
            barcode = d.barcode || '';
            category = d.category || '';
            unit = d.unit || '';
            cost = d.cost || 0;
            sale = d.sale || 0;
            qty = d.qty || 0;
            minQty = d.minQty || 5;
        }
        document.getElementById('editProductForm').action = '/products/' + id;
        document.getElementById('editProdName').value = name;
        document.getElementById('editProdBarcode').value = barcode;
        document.getElementById('editProdCategory').value = category;
        document.getElementById('editProdUnit').value = unit;
        document.getElementById('editProdCost').value = cost;
        document.getElementById('editProdSale').value = sale;
        document.getElementById('editProdQty').value = qty;
        document.getElementById('editProdMinQty').value = minQty;
        document.getElementById('editProductModal').classList.remove('hidden');
    }
</script>

<!-- Modal: Edit Product -->
<div id="editProductModal" class="hidden fixed inset-0 bg-black/50 backdrop-blur-sm z-50 flex items-center justify-center p-4 no-print">
    <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl space-y-4">
        <div class="flex justify-between items-center border-b pb-3">
            <h3 class="font-bold text-[#1F2E4A]">{{ t('تعديل بيانات الصنف') }}</h3>
            <button type="button" onclick="document.getElementById('editProductModal').classList.add('hidden')" class="text-gray-400 hover:text-gray-600 text-xl font-bold">&times;</button>
        </div>
        <form id="editProductForm" method="POST" action="" class="space-y-3 text-xs">
            @csrf
            @method('PUT')
            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('اسم الصنف') }}</label>
                <input type="text" name="name" id="editProdName" required class="w-full border rounded-lg p-2 font-bold">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('الباركود الدولي (Barcode)') }}</label>
                    <input type="text" name="barcode" id="editProdBarcode" class="w-full border rounded-lg p-2 font-mono">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('التصنيف / العائلة') }}</label>
                    <input type="text" name="category" id="editProdCategory" class="w-full border rounded-lg p-2">
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('سعر التكلفة (شراء)') }}</label>
                    <input type="number" step="0.001" min="0" name="cost_price" id="editProdCost" required class="w-full border rounded-lg p-2 font-mono">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('سعر البيع') }}</label>
                    <input type="number" step="0.001" min="0" name="sale_price" id="editProdSale" required class="w-full border rounded-lg p-2 font-mono font-bold">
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


