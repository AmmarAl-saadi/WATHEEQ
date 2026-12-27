@extends('layouts.app')

@section('title', t('سند تعديل أسعار البيع | وثيق ERP'))

@section('content')
@php
    $currency = $tenant->currency ?? 'JOD';
    $isEn = app()->getLocale() === 'en';
    $categories = $products->pluck('category')
        ->map(fn ($c) => trim((string) $c))
        ->filter()
        ->unique()
        ->sort()
        ->values();
@endphp
<div class="space-y-3 font-sans text-xs min-w-0 max-w-full" dir="{{ $isEn ? 'ltr' : 'rtl' }}">

    <form method="POST" action="{{ route('erp.price_adjustment.store') }}" id="priceAdjustmentForm" onsubmit="return confirmPriceAdjustmentSubmit()">
        @csrf

        <!-- Top Tool Command Ribbon -->
        <div class="bg-white p-2.5 rounded-xl border border-gray-200 shadow-sm flex flex-wrap items-center justify-between gap-2 no-print">
            <div class="flex items-center gap-1.5 flex-wrap">
                <button type="submit" class="px-4 py-1.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded font-bold shadow-sm transition">
                    {{ t('تطبيق وحفظ التعديل') }}
                </button>
                <a href="{{ route('erp.price_lists') }}" class="px-3 py-1.5 bg-sky-50 hover:bg-sky-100 text-sky-800 rounded font-bold border border-sky-200 transition">
                    {{ t('فئات سعر البيع') }}
                </a>
                <a href="{{ route('erp.price_adjustment.editor') }}" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                    {{ t('جديد') }}
                </a>
            </div>

            <div class="flex items-center gap-2 flex-wrap">
                <span class="px-2.5 py-1 bg-emerald-500 text-white font-bold rounded text-[11px]">
                    {{ t('جديد') }}
                </span>
                <span class="font-bold text-gray-800 text-sm">
                    {{ t('سند تعديل أسعار البيع') }}
                </span>
            </div>
        </div>

        <!-- Master Document Header Meta Box -->
        <div class="bg-[#F8F9FA] p-3.5 rounded-xl border border-gray-200 shadow-sm space-y-3 mt-3">
            <div class="grid grid-cols-1 md:grid-cols-12 gap-2.5 items-center">
                <div class="md:col-span-3 flex items-center gap-2 min-w-0">
                    <span class="w-16 shrink-0 font-bold text-gray-600 text-start">{{ t('الرقم:') }}</span>
                    <input type="text" name="voucher_no" value="PRC-ADJ-{{ sprintf('%04d', $nextNo) }}" readonly class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1 font-mono font-bold text-gray-800 text-center">
                </div>

                <div class="md:col-span-3 flex items-center gap-2 min-w-0">
                    <span class="w-16 shrink-0 font-bold text-gray-600 text-start">{{ t('من تاريخ:') }}</span>
                    <input type="date" name="from_date" value="{{ date('Y-m-d') }}" required class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1 font-mono text-center">
                </div>

                <div class="md:col-span-3 flex items-center gap-2 min-w-0">
                    <span class="w-16 shrink-0 font-bold text-gray-600 text-start">{{ t('إلى تاريخ:') }}</span>
                    <input type="date" name="to_date" value="{{ date('Y-m-d', strtotime('+30 days')) }}" required class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1 font-mono text-center">
                </div>

                <div class="md:col-span-3 flex items-center gap-2 min-w-0">
                    <span class="w-14 shrink-0 font-bold text-gray-600 text-start">{{ t('الاسم:') }}</span>
                    <input type="text" name="notes" placeholder="{{ t('وصف تعديل الأسعار...') }}" class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1 font-bold">
                </div>
            </div>
        </div>

        <!-- Filter & Adjustment Matrix -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-4 mt-3">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b pb-2">
                <h4 class="font-black text-[#1F2E4A] text-sm">{{ t('محددات الأصناف وتعديل الأسعار:') }}</h4>
                <span class="text-[11px] font-bold text-gray-500">
                    {{ t('العدد:') }} <strong id="paMatchCount" class="font-mono text-[#1F2E4A]">{{ $products->count() }}</strong> {{ t('صنف') }}
                </span>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="space-y-2.5">
                    <div class="flex flex-col sm:flex-row sm:items-center gap-1.5 sm:gap-2">
                        <span class="sm:w-28 shrink-0 font-bold text-gray-700 text-start">{{ t('التصنيف:') }}</span>
                        <select name="category" id="paCategoryFilter" onchange="filterPriceAdjustmentProducts()" class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1.5 font-bold">
                            <option value="">{{ t('جميع التصنيفات') }}</option>
                            @foreach($categories as $cat)
                                <option value="{{ $cat }}">{{ $cat }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="flex flex-col sm:flex-row sm:items-center gap-1.5 sm:gap-2">
                        <span class="sm:w-28 shrink-0 font-bold text-gray-700 text-start">{{ t('العلامة التجارية:') }}</span>
                        <input type="text" name="brand" id="paBrandFilter" value="{{ old('brand') }}" oninput="filterPriceAdjustmentProducts()" placeholder="{{ t('مثال: Samsung, Dell...') }}" class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1.5">
                    </div>
                </div>

                <div class="space-y-2.5">
                    <div class="flex flex-col sm:flex-row sm:items-center gap-1.5 sm:gap-2">
                        <span class="sm:w-28 shrink-0 font-bold text-gray-700 text-start">{{ t('حسب الصنف:') }}</span>
                        <select name="product_id" id="paProductSelect" data-no-search="1" onchange="updatePriceAdjustmentMatchCount()" class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1.5 font-bold">
                            <option value="">{{ t('اختر صنفاً محدداً (اختياري)...') }}</option>
                            @foreach($products as $prod)
                                <option value="{{ $prod->id }}" data-category="{{ trim((string) ($prod->category ?? '')) }}" data-brand="{{ strtolower(trim((string) ($prod->brand ?? ''))) }}" data-search="{{ strtolower(trim(($prod->code ?? '') . ' ' . ($prod->name ?? '') . ' ' . ($prod->brand ?? '') . ' ' . ($prod->custom_data ?? ''))) }}" @selected((string) old('product_id') === (string) $prod->id)>
                                    {{ $prod->code }} - {{ $prod->name }} ({{ number_format((float) $prod->sale_price, 3) }} {{ $currency }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="flex flex-col sm:flex-row sm:items-center gap-1.5 sm:gap-2">
                        <span class="sm:w-28 shrink-0 font-bold text-gray-700 text-start">{{ t('فئات سعر البيع:') }}</span>
                        <select name="price_target" class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1.5 font-bold">
                            <option value="sale_price">{{ t('سعر البيع') }}</option>
                            <option value="cost_price">{{ t('سعر التكلفة') }}</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Actual Price Change Formula (Mandatory Adjustment Inputs) -->
            <div class="p-3.5 rounded-xl bg-blue-50/70 border border-blue-200 grid grid-cols-1 md:grid-cols-3 gap-3 items-end">
                <div>
                    <label class="block font-black text-[#1F2E4A] mb-1">{{ t('طريقة تعديل السعر *') }}</label>
                    <select name="adjustment_mode" required class="w-full bg-white border border-gray-300 rounded-lg px-2.5 py-2 font-bold">
                        <option value="percent_increase">{{ t('زيادة بنسبة مئوية (+ %)') }}</option>
                        <option value="percent_decrease">{{ t('تخفيض بنسبة مئوية (- %)') }}</option>
                        <option value="fixed_increase">{{ t('زيادة بمبلغ ثابت (+)') }}</option>
                        <option value="fixed_decrease">{{ t('تخفيض بمبلغ ثابت (-)') }}</option>
                        <option value="set_price">{{ t('تثبيت سعر جديد محدد (=)') }}</option>
                    </select>
                </div>
                <div>
                    <label class="block font-black text-[#1F2E4A] mb-1">{{ t('قيمة التعديل (نسبة % أو مبلغ) *') }}</label>
                    <input type="number" step="0.001" min="0" name="adjustment_value" required placeholder="10" class="w-full bg-white border border-gray-300 rounded-lg px-3 py-2 font-mono font-bold text-center text-[#1F2E4A]">
                </div>
                <div class="text-[11px] text-gray-600 font-medium leading-relaxed">
                    {{ t('سيتم تحديث أسعار الأصناف المطابقة في قاعدة البيانات بدقة 3 خانات عشرية وحفظ سند التعديل للتدقيق.') }}
                </div>
            </div>

            <!-- Action Button -->
            <div class="pt-3 border-t flex flex-wrap justify-between items-center gap-2">
                <span class="text-xs text-gray-500 font-medium">{{ t('سيتم تطبيق التعديلات على كافة الأصناف المطابقة للشروط المحددة أعلاه فور الحفظ.') }}</span>
                <button type="submit" class="px-6 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded font-bold shadow-sm transition">
                    {{ t('تطبيق وحفظ التعديل') }}
                </button>
            </div>
        </div>
    </form>

    @if(isset($vouchers) && $vouchers->isNotEmpty())
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-4 py-2.5 border-b bg-gray-50 font-black text-[#1F2E4A]">{{ t('سندات تعديل الأسعار') }}</div>
            <div class="overflow-x-auto w-full max-w-full">
                <table class="w-full text-start text-xs">
                    <thead class="bg-[#1F2E4A] text-white font-bold">
                        <tr>
                            <th class="py-2 px-3">{{ t('رقم السند') }}</th>
                            <th class="py-2 px-3">{{ t('التصنيف') }}</th>
                            <th class="py-2 px-3">{{ t('العلامة التجارية') }}</th>
                            <th class="py-2 px-3">{{ t('من تاريخ') }}</th>
                            <th class="py-2 px-3">{{ t('إلى تاريخ') }}</th>
                            <th class="py-2 px-3">{{ t('ملاحظات') }}</th>
                            <th class="py-2 px-3 text-center">{{ t('الحالة') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($vouchers as $v)
                            <tr class="hover:bg-gray-50">
                                <td class="py-2 px-3 font-mono font-bold text-[#1F2E4A]">{{ $v->voucher_no }}</td>
                                <td class="py-2 px-3">{{ $v->category ?: t('جميع التصنيفات') }}</td>
                                <td class="py-2 px-3">{{ $v->brand ?: '—' }}</td>
                                <td class="py-2 px-3 font-mono">{{ $v->from_date }}</td>
                                <td class="py-2 px-3 font-mono">{{ $v->to_date }}</td>
                                <td class="py-2 px-3 text-gray-600">{{ $v->notes ?: '—' }}</td>
                                <td class="py-2 px-3 text-center">
                                    <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-bold">{{ $v->status }}</span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

</div>

<script>
    const paAllProductOptions = Array.from(document.querySelectorAll('#paProductSelect option')).slice(1).map(function (opt) {
        return {
            value: opt.value,
            text: opt.textContent,
            category: opt.getAttribute('data-category') || '',
            search: opt.getAttribute('data-search') || opt.textContent.toLowerCase()
        };
    });

    function paMatchesFilters(item, cat, brand) {
        if (cat && item.category !== cat) return false;
        if (brand && item.search.indexOf(brand) === -1) return false;
        return true;
    }

    function filterPriceAdjustmentProducts() {
        const cat = (document.getElementById('paCategoryFilter').value || '').trim();
        const brand = (document.getElementById('paBrandFilter')?.value || '').trim().toLowerCase();
        const sel = document.getElementById('paProductSelect');
        const current = sel.value;
        const placeholder = sel.options[0];
        sel.innerHTML = '';
        sel.appendChild(placeholder);

        let matched = 0;
        paAllProductOptions.forEach(function (item) {
            if (paMatchesFilters(item, cat, brand)) {
                const opt = document.createElement('option');
                opt.value = item.value;
                opt.textContent = item.text;
                opt.setAttribute('data-category', item.category);
                opt.setAttribute('data-search', item.search);
                if (item.value === current) {
                    opt.selected = true;
                }
                sel.appendChild(opt);
                matched++;
            }
        });

        updatePriceAdjustmentMatchCount(matched);
    }

    function updatePriceAdjustmentMatchCount(filteredCount) {
        const sel = document.getElementById('paProductSelect');
        const countEl = document.getElementById('paMatchCount');
        if (!countEl) return;
        if (sel.value) {
            countEl.textContent = '1';
        } else if (typeof filteredCount === 'number') {
            countEl.textContent = String(filteredCount);
        } else {
            const cat = (document.getElementById('paCategoryFilter').value || '').trim();
            const brand = (document.getElementById('paBrandFilter')?.value || '').trim().toLowerCase();
            const count = paAllProductOptions.filter(function (i) { return paMatchesFilters(i, cat, brand); }).length;
            countEl.textContent = String(count);
        }
    }

    function confirmPriceAdjustmentSubmit() {
        const cat = (document.getElementById('paCategoryFilter')?.value || '').trim();
        const brand = (document.getElementById('paBrandFilter')?.value || '').trim().toLowerCase();
        const prodId = (document.getElementById('paProductSelect')?.value || '').trim();
        const matched = prodId
            ? 1
            : paAllProductOptions.filter(function (i) { return paMatchesFilters(i, cat, brand); }).length;

        if (matched === 0) {
            alert(@json(t('لا توجد أصناف مطابقة للفلاتر المحددة (التصنيف / العلامة التجارية). تم إيقاف التعديل لمنع تعديل أصناف غير مقصودة.')));
            return false;
        }

        if (!prodId && !cat && !brand) {
            return confirm(@json(t('تنبيه: لم تقم بتحديد صنف أو تصنيف أو علامة تجارية — سيتم تعديل أسعار كافة أصناف المنشأة (:count صنف). هل تريد المتابعة؟', ['count' => $products->count()])));
        }

        return true;
    }
</script>
@endsection
