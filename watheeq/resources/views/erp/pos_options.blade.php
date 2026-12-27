@extends('layouts.app')

@section('title', t('خيارات وإعدادات وثيق POS | وثيق ERP'))

@section('content')
@php
    $isEn = app()->getLocale() === 'en';
    $isRestaurant = ($tenant->industry_profile ?? '') === 'restaurant';
    $opt = $posOptions ?? [];
    $v = static fn (string $k, mixed $default = '') => (string) ($opt[$k] ?? $default);
@endphp
<div class="space-y-4 font-sans text-xs min-w-0" dir="{{ $isEn ? 'ltr' : 'rtl' }}">

    <form method="POST" action="{{ route('erp.pos.options.store') }}">
        @csrf

        <!-- Top Tool Command Ribbon -->
        <div class="bg-white p-2.5 rounded-xl border border-gray-200 shadow-sm flex flex-wrap items-center justify-between gap-2 no-print">
            <div class="flex items-center gap-2 flex-wrap">
                <button type="submit" class="px-5 py-1.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded font-bold shadow-sm transition inline-flex items-center gap-1">
                    <i class="bi bi-check2-circle"></i> {{ t('حفظ الإعدادات') }}
                </button>
                <a href="{{ route('erp.pos') }}" class="px-4 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                    {{ t('فتح شاشة الكاشير POS') }}
                </a>
                <a href="{{ route('erp.pos.hub') }}" class="px-4 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                    {{ t('مركز إدارة POS') }}
                </a>
            </div>
            <div class="flex items-center gap-2">
                <span class="text-sm font-black text-gray-800">{{ $isRestaurant ? t('خيارات نقاط البيع (مطعم / ضيافة)') : t('خيارات وإعدادات نقاط البيع (POS)') }}</span>
                <span class="bg-[#1F2E4A] text-white text-[11px] px-2 py-0.5 rounded font-black">{{ t('وثيق POS') }}</span>
            </div>
        </div>

        <!-- 5 Tabs Navigation -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden mt-3">
            <div class="flex flex-wrap items-center gap-1 border-b border-gray-200 bg-gray-50 p-1.5 text-xs font-bold">
                <button type="button" onclick="switchPosTab('print')" id="pos-btn-print" class="pos-tab-btn px-4 py-1.5 rounded text-white bg-[#1F2E4A]">{{ t('طباعة') }}</button>
                <button type="button" onclick="switchPosTab('financial')" id="pos-btn-financial" class="pos-tab-btn px-4 py-1.5 rounded text-gray-600 hover:bg-gray-200">{{ t('معلومات مالية') }}</button>
                <button type="button" onclick="switchPosTab('display')" id="pos-btn-display" class="pos-tab-btn px-4 py-1.5 rounded text-gray-600 hover:bg-gray-200">{{ t('إظهار / إخفاء') }}</button>
                <button type="button" onclick="switchPosTab('pos_options')" id="pos-btn-pos_options" class="pos-tab-btn px-4 py-1.5 rounded text-gray-600 hover:bg-gray-200">{{ t('خيارات الـ POS') }}</button>
                <button type="button" onclick="switchPosTab('terminals')" id="pos-btn-terminals" class="pos-tab-btn px-4 py-1.5 rounded text-gray-600 hover:bg-gray-200">POS TERMINALS</button>
            </div>

            <!-- Tab 1: طباعة (All inputs bound to $posOptions — QA-054) -->
            <div id="pos-pane-print" class="pos-tab-pane p-5 space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="space-y-3 bg-gray-50/50 p-4 rounded-xl border border-gray-200">
                        <div>
                            <label class="block text-gray-700 font-bold mb-1">{{ t('عنوان الملاحظات الأولى بالفاتورة:') }}</label>
                            <input type="text" name="print_header_1" value="{{ $v('print_header_1', 'أهلاً وسهلاً بكم في متجرنا') }}" class="w-full border rounded px-3 py-1.5 bg-white font-bold">
                        </div>
                        <div>
                            <label class="block text-gray-700 font-bold mb-1">{{ t('عنوان الملاحظات الثانية بالفاتورة:') }}</label>
                            <input type="text" name="print_header_2" value="{{ $v('print_header_2', 'البضاعة المباعة ترد وتستبدل خلال 3 أيام') }}" class="w-full border rounded px-3 py-1.5 bg-white">
                        </div>
                        <div class="grid grid-cols-3 gap-2">
                            <div>
                                <label class="block text-gray-700 font-bold mb-1">{{ t('عرض الشعار (px):') }}</label>
                                <input type="number" min="20" max="300" name="logo_width" value="{{ $v('logo_width', '80') }}" class="w-full border rounded px-2 py-1.5 bg-white text-center font-bold">
                            </div>
                            <div>
                                <label class="block text-gray-700 font-bold mb-1">{{ t('طول الشعار (px):') }}</label>
                                <input type="number" min="20" max="300" name="logo_height" value="{{ $v('logo_height', '120') }}" class="w-full border rounded px-2 py-1.5 bg-white text-center font-bold">
                            </div>
                            <div>
                                <label class="block text-gray-700 font-bold mb-1">{{ t('عدد النسخ:') }}</label>
                                <input type="number" min="1" max="5" name="receipt_copies" value="{{ $v('receipt_copies', '1') }}" class="w-full border rounded px-2 py-1.5 bg-white text-center font-bold">
                            </div>
                        </div>
                    </div>

                    <div class="space-y-3 bg-gray-50/50 p-4 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between p-2 bg-white rounded border">
                            <span class="font-bold text-gray-800">{{ t('طباعة الفاتورة بعد التسديد تلقائياً:') }}</span>
                            <select name="auto_print_after_pay" class="border rounded px-3 py-1 font-bold">
                                <option value="1" @selected($v('auto_print_after_pay', '1') === '1')>{{ t('نعم') }}</option>
                                <option value="0" @selected($v('auto_print_after_pay', '1') === '0')>{{ t('لا') }}</option>
                            </select>
                        </div>
                        <div class="flex items-center justify-between p-2 bg-white rounded border">
                            <span class="font-bold text-gray-800">{{ t('طباعة فواتير ضريبية (شاملة JoFotara QR):') }}</span>
                            <select name="print_tax_invoice" class="border rounded px-3 py-1 font-bold text-emerald-700">
                                <option value="1" @selected($v('print_tax_invoice', '1') === '1')>{{ t('نعم') }}</option>
                                <option value="0" @selected($v('print_tax_invoice', '1') === '0')>{{ t('لا') }}</option>
                            </select>
                        </div>
                        @if($isRestaurant)
                        <div class="flex items-center justify-between p-2 bg-white rounded border">
                            <span class="font-bold text-gray-800">{{ t('أوامر الطباعة للمطبخ (Kitchen Orders):') }}</span>
                            <select name="kitchen_print_command" class="border rounded px-3 py-1 font-bold">
                                <option value="نعم" @selected($v('kitchen_print_command', 'لا') === 'نعم')>{{ t('نعم') }}</option>
                                <option value="لا" @selected($v('kitchen_print_command', 'لا') === 'لا')>{{ t('لا') }}</option>
                                <option value="الكل" @selected($v('kitchen_print_command', 'لا') === 'الكل')>{{ t('الكل') }}</option>
                            </select>
                        </div>
                        <div class="flex items-center justify-between p-2 bg-white rounded border">
                            <span class="font-bold text-gray-800">{{ t('إظهار الرقم الأصلي إلى المطبخ:') }}</span>
                            <select name="show_original_no_kitchen" class="border rounded px-3 py-1 font-bold">
                                <option value="1" @selected($v('show_original_no_kitchen', '0') === '1')>{{ t('نعم') }}</option>
                                <option value="0" @selected($v('show_original_no_kitchen', '0') === '0')>{{ t('لا') }}</option>
                            </select>
                        </div>
                        @endif
                    </div>
                </div>
            </div>

            <!-- Tab 2: معلومات مالية -->
            <div id="pos-pane-financial" class="pos-tab-pane hidden p-5 space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="space-y-3 bg-gray-50/50 p-4 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between p-2 bg-white rounded border">
                            <span class="font-bold text-gray-800">{{ t('فتح صندوق الكاش عند التسديد (Drawer Kick):') }}</span>
                            <select name="open_cash_drawer" class="border rounded px-3 py-1 font-bold">
                                <option value="1" @selected($v('open_cash_drawer', '1') === '1')>{{ t('نعم') }}</option>
                                <option value="0" @selected($v('open_cash_drawer', '1') === '0')>{{ t('لا') }}</option>
                            </select>
                        </div>
                        <div class="flex items-center justify-between p-2 bg-white rounded border">
                            <span class="font-bold text-gray-800">{{ t('الخصم في الفاتورة:') }}</span>
                            <select name="pos_discount_type" class="border rounded px-3 py-1 font-bold">
                                <option value="value_or_pct" @selected($v('pos_discount_type', 'value_or_pct') === 'value_or_pct')>{{ t('القيمة / نسبة') }}</option>
                                <option value="value_only" @selected($v('pos_discount_type', 'value_or_pct') === 'value_only')>{{ t('قيمة فقط') }}</option>
                                <option value="pct_only" @selected($v('pos_discount_type', 'value_or_pct') === 'pct_only')>{{ t('نسبة فقط') }}</option>
                            </select>
                        </div>
                        @if($isRestaurant)
                        <div class="flex items-center justify-between p-2 bg-white rounded border">
                            <span class="font-bold text-gray-800">{{ t('نسبة خدمة الصالة % (Service Charge):') }}</span>
                            <input type="number" step="0.1" min="0" max="50" name="service_charge_pct" value="{{ $v('service_charge_pct', '0.0') }}" class="w-24 text-center border rounded px-2 py-1 font-bold">
                        </div>
                        @endif
                        <div class="flex items-center justify-between p-2 bg-white rounded border">
                            <span class="font-bold text-gray-800">{{ t('احتساب الباقي بكل العملات:') }}</span>
                            <select name="calc_change_all_currencies" class="border rounded px-3 py-1 font-bold">
                                <option value="1" @selected($v('calc_change_all_currencies', '1') === '1')>{{ t('نعم') }}</option>
                                <option value="0" @selected($v('calc_change_all_currencies', '1') === '0')>{{ t('لا') }}</option>
                            </select>
                        </div>
                    </div>

                    <div class="space-y-3 bg-gray-50/50 p-4 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between p-2 bg-white rounded border">
                            <span class="font-bold text-gray-800">{{ t('السماح بالدفع المقسّم (نقدي + بطاقة):') }}</span>
                            <select name="allow_partial_payment" class="border rounded px-3 py-1 font-bold">
                                <option value="1" @selected($v('allow_partial_payment', '1') === '1')>{{ t('نعم') }}</option>
                                <option value="0" @selected($v('allow_partial_payment', '1') === '0')>{{ t('لا') }}</option>
                            </select>
                        </div>
                        <div class="flex items-center justify-between p-2 bg-white rounded border">
                            <span class="font-bold text-gray-800">{{ t('البيع بالسالب = مردودات مبيعات:') }}</span>
                            <select name="negative_sale_as_return" class="border rounded px-3 py-1 font-bold">
                                <option value="1" @selected($v('negative_sale_as_return', '0') === '1')>{{ t('نعم') }}</option>
                                <option value="0" @selected($v('negative_sale_as_return', '0') === '0')>{{ t('لا') }}</option>
                            </select>
                        </div>
                        <div class="flex items-center justify-between p-2 bg-white rounded border">
                            <span class="font-bold text-gray-800">{{ t('حملة نقاط ولاء العملاء (Loyalty Points):') }}</span>
                            <select name="loyalty_campaign_active" class="border rounded px-3 py-1 font-bold text-blue-700">
                                <option value="1" @selected($v('loyalty_campaign_active', '1') === '1')>{{ t('مفعلة على مجموع الفاتورة') }}</option>
                                <option value="0" @selected($v('loyalty_campaign_active', '1') === '0')>{{ t('غير مفعلة') }}</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tab 3: خيارات الـ POS -->
            <div id="pos-pane-pos_options" class="pos-tab-pane hidden p-5 space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="space-y-3 bg-gray-50/50 p-4 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between p-2 bg-white rounded border gap-2">
                            <span class="font-bold text-gray-800">{{ t('العميل الافتراضي لنقطة البيع:') }}</span>
                            <select name="default_customer_id" class="border rounded px-2 py-1 font-bold max-w-[200px]">
                                <option value="">{{ t('عميل نقدي سريع (Walk-In)') }}</option>
                                @foreach(($customers ?? collect()) as $c)
                                    <option value="{{ $c->id }}" @selected($v('default_customer_id', '') === (string) $c->id)>{{ $c->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="flex items-center justify-between p-2 bg-white rounded border">
                            <span class="font-bold text-gray-800">{{ t('السماح بالبيع بدون وردية مفتوحة:') }}</span>
                            <select name="allow_checkout_without_shift" class="border rounded px-3 py-1 font-bold">
                                <option value="0" @selected($v('allow_checkout_without_shift', '0') === '0')>{{ t('لا (إلزام فتح وردية)') }}</option>
                                <option value="1" @selected($v('allow_checkout_without_shift', '0') === '1')>{{ t('نعم') }}</option>
                            </select>
                        </div>
                        <div class="flex items-center justify-between p-2 bg-white rounded border">
                            <span class="font-bold text-gray-800">{{ t('عدد الأصناف في السطر:') }}</span>
                            <input type="number" min="2" max="6" name="items_per_row" value="{{ $v('items_per_row', '4') }}" class="w-20 text-center border rounded px-2 py-1 font-bold">
                        </div>
                        @if($isRestaurant)
                        <div class="flex items-center justify-between p-2 bg-white rounded border">
                            <span class="font-bold text-gray-800">{{ t('Take Away هو الخيار الأساسي:') }}</span>
                            <select name="takeaway_default" class="border rounded px-3 py-1 font-bold">
                                <option value="1" @selected($v('takeaway_default', '1') === '1')>{{ t('نعم') }}</option>
                                <option value="0" @selected($v('takeaway_default', '1') === '0')>{{ t('لا (صالة / طاولات)') }}</option>
                            </select>
                        </div>
                        <div class="flex items-center justify-between p-2 bg-white rounded border">
                            <span class="font-bold text-gray-800">{{ t('تلوين الطاولة قبل موعد الحجز بعدد دقائق:') }}</span>
                            <input type="number" name="table_color_minutes_before" value="{{ $v('table_color_minutes_before', '20') }}" class="w-20 text-center border rounded px-2 py-1 font-bold text-[#1F2E4A]">
                        </div>
                        <div class="flex items-center justify-between p-2 bg-white rounded border">
                            <span class="font-bold text-gray-800">{{ t('عدد الطاولات في السطر (عرض الشبكة):') }}</span>
                            <input type="number" name="tables_per_row" value="{{ $v('tables_per_row', '10') }}" class="w-20 text-center border rounded px-2 py-1 font-bold">
                        </div>
                        @endif
                    </div>

                    <div class="space-y-3 bg-gray-50/50 p-4 rounded-xl border border-gray-200">
                        <div class="flex items-center justify-between p-2 bg-white rounded border">
                            <span class="font-bold text-gray-800">{{ t('السعر عند الإدخال في الفواتير يشمل الضريبة:') }}</span>
                            <select name="pos_tax_inclusive_default" class="border rounded px-3 py-1 font-bold text-emerald-800 bg-emerald-50">
                                <option value="1" @selected($v('pos_tax_inclusive_default', '0') === '1')>{{ t('نعم (السعر شامل الضريبة)') }}</option>
                                <option value="0" @selected($v('pos_tax_inclusive_default', '0') === '0')>{{ t('لا (تُضاف الضريبة على الإجمالي)') }}</option>
                            </select>
                        </div>
                        @if($isRestaurant)
                        <div class="flex items-center justify-between p-2 bg-white rounded border">
                            <span class="font-bold text-gray-800">{{ t('نقل الطاولات بالسحب والإفلات (Drag & Drop):') }}</span>
                            <select name="drag_drop_tables" class="border rounded px-3 py-1 font-bold">
                                <option value="1" @selected($v('drag_drop_tables', '1') === '1')>{{ t('نعم') }}</option>
                                <option value="0" @selected($v('drag_drop_tables', '1') === '0')>{{ t('لا') }}</option>
                            </select>
                        </div>
                        @endif
                        <div class="flex items-center justify-between p-2 bg-white rounded border">
                            <span class="font-bold text-gray-800">{{ t('تحويل الحركات آلياً إلى المحاسبة المركزية:') }}</span>
                            <select name="auto_sync_accounting" class="border rounded px-3 py-1 font-bold">
                                <option value="1" @selected($v('auto_sync_accounting', '1') === '1')>{{ t('نعم (فوري مع كل فاتورة)') }}</option>
                                <option value="0" @selected($v('auto_sync_accounting', '1') === '0')>{{ t('عند إقفال الوردية فقط') }}</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tab 4: إظهار / إخفاء (Hidden 0 fallback + bound @checked — QA-054) -->
            <div id="pos-pane-display" class="pos-tab-pane hidden p-5 space-y-4">
                <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-3">
                    <label class="flex items-center gap-2 p-2.5 bg-gray-50 rounded border cursor-pointer font-bold">
                        <input type="hidden" name="show_customer_search" value="0">
                        <input type="checkbox" name="show_customer_search" value="1" @checked($v('show_customer_search', '1') === '1') class="w-4 h-4 text-[#1F2E4A] rounded">
                        <span>{{ t('إظهار اختيار العملاء') }}</span>
                    </label>
                    <label class="flex items-center gap-2 p-2.5 bg-gray-50 rounded border cursor-pointer font-bold">
                        <input type="hidden" name="show_discount_button" value="0">
                        <input type="checkbox" name="show_discount_button" value="1" @checked($v('show_discount_button', '1') === '1') class="w-4 h-4 text-[#1F2E4A] rounded">
                        <span>{{ t('إظهار خانة الخصم') }}</span>
                    </label>
                    <label class="flex items-center gap-2 p-2.5 bg-gray-50 rounded border cursor-pointer font-bold">
                        <input type="hidden" name="show_product_image" value="0">
                        <input type="checkbox" name="show_product_image" value="1" @checked($v('show_product_image', '0') === '1') class="w-4 h-4 text-[#1F2E4A] rounded">
                        <span>{{ t('إظهار صورة الصنف') }}</span>
                    </label>
                    <label class="flex items-center gap-2 p-2.5 bg-gray-50 rounded border cursor-pointer font-bold">
                        <input type="hidden" name="show_pending_bills" value="0">
                        <input type="checkbox" name="show_pending_bills" value="1" @checked($v('show_pending_bills', '1') === '1') class="w-4 h-4 text-[#1F2E4A] rounded">
                        <span>{{ t('إظهار تعليق واسترجاع الفواتير') }}</span>
                    </label>
                </div>
            </div>

            <!-- Tab 5: POS Terminals (All inputs carry real name attributes & persist — QA-054) -->
            <div id="pos-pane-terminals" class="pos-tab-pane hidden p-5 space-y-3 overflow-x-auto">
                <table class="w-full border-collapse border border-gray-200 text-start">
                    <thead>
                        <tr class="bg-gray-100 text-gray-700 font-bold">
                            <th class="p-2 border">{{ t('رقم الجهاز') }}</th>
                            <th class="p-2 border">{{ t('اسم نقطة البيع (Terminal Name)') }}</th>
                            <th class="p-2 border">{{ t('المستودع الافتراضي') }}</th>
                            <th class="p-2 border">{{ t('صندوق الكاشير الافتراضي') }}</th>
                            <th class="p-2 border">{{ t('طابعة الفواتير (Thermal Printer)') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="p-2 border font-bold text-center">
                                <input type="text" name="terminal_code" value="{{ $v('terminal_code', 'POS-01') }}" class="w-24 text-center border rounded px-2 py-1 font-mono font-bold">
                            </td>
                            <td class="p-2 border">
                                <input type="text" name="terminal_name" value="{{ $v('terminal_name', 'كاشير نقطة البيع الرئيسي') }}" class="w-full border rounded px-2 py-1">
                            </td>
                            <td class="p-2 border">
                                <input type="text" name="terminal_warehouse" value="{{ $v('terminal_warehouse', 'المستودع الرئيسي') }}" class="w-full border rounded px-2 py-1">
                            </td>
                            <td class="p-2 border">
                                <input type="text" name="terminal_cashbox" value="{{ $v('terminal_cashbox', 'صندوق كاشير 1') }}" class="w-full border rounded px-2 py-1">
                            </td>
                            <td class="p-2 border">
                                <input type="text" name="terminal_printer" value="{{ $v('terminal_printer', 'Thermal 80mm (USB)') }}" class="w-full border rounded px-2 py-1">
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </form>
</div>

<script>
function switchPosTab(tabId) {
    document.querySelectorAll('.pos-tab-pane').forEach(el => el.classList.add('hidden'));
    document.querySelectorAll('.pos-tab-btn').forEach(el => {
        el.classList.remove('bg-[#1F2E4A]', 'text-white');
        el.classList.add('text-gray-600');
    });

    const activePane = document.getElementById('pos-pane-' + tabId);
    const activeBtn = document.getElementById('pos-btn-' + tabId);
    if (activePane) activePane.classList.remove('hidden');
    if (activeBtn) {
        activeBtn.classList.add('bg-[#1F2E4A]', 'text-white');
        activeBtn.classList.remove('text-gray-600');
    }
}
</script>
@endsection
