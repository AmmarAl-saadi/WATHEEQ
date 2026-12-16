@extends('layouts.app')

@section('title', 'الفواتير والسندات | وثيق ERP')

@section('content')
@php
    $hasMod = isset($hasModule) && is_callable($hasModule) ? $hasModule : static fn (string $m): bool => true;
@endphp
<div class="space-y-6" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

    <!-- Header & Action Bar -->
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
        <div>
            <div class="flex items-center gap-2">
                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A] border border-[#1F2E4A]/20">{{ t('الحركات المالية والمخزنية') }}</span>
                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A] border border-[#1F2E4A]/20">{{ t('الفواتير والسندات') }}</span>
            </div>
            <h1 class="text-xl font-black text-gray-900 mt-1">{{ t('مركز التحكم بالفواتير والسندات وضبط المخزون') }}</h1>
            <p class="text-xs text-gray-500">{{ t('الفواتير، الإرساليات، السندات المالية، محفظة الشيكات، الإشعارات الدائنة والمدينة، وضبط المخازن') }}</p>
        </div>
        <div class="flex gap-2 flex-wrap">
            <a href="{{ route('erp.jofotara.hub') }}" class="px-4 py-2 bg-[#343A40] hover:bg-black text-white rounded-xl text-xs font-bold transition shadow-sm">
                {{ t('الفوترة الوطنية (JoFotara)') }}
            </a>
            <a href="{{ route('erp.invoices.editor', ['type' => 'sale']) }}" class="px-4 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-xl text-xs font-bold transition shadow-sm">
                {{ t('+ فاتورة مبيعات') }}
            </a>
            <a href="{{ route('erp.vouchers.payment_editor') }}" class="px-4 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-xl text-xs font-bold transition shadow-sm">
                {{ t('+ سند صرف ودفع') }}
            </a>
            <a href="{{ route('erp.journals.editor') }}" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl text-xs font-bold transition border">
                {{ t('+ قيد يومية') }}
            </a>
        </div>
    </div>

    <!-- 12 Master Cards Grid (مطابقة تماماً لفيديو وثيق الأصلي Frame 75) -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">

        <!-- Card 1: الفواتير -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('1. الفواتير') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-700">{{ t('فوترة') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <a href="{{ route('erp.jofotara.hub') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span class="text-[#1F2E4A] font-bold">{{ t('• الربط مع الفوترة الوطنية (JoFotara)') }}</span>
                    <span class="text-[9px] bg-[#1F2E4A]/10 text-[#1F2E4A] px-1 rounded font-bold">ISTD</span>
                </a>
                <a href="{{ route('erp.invoices.editor', ['type' => 'sale']) }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• فاتورة مبيعات') }}</span>
                    <span class="text-[9px] text-[#1F2E4A] font-bold">{{ t('محطة') }}</span>
                </a>
                <a href="{{ route('erp.invoices.editor', ['type' => 'purchase']) }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• فاتورة مشتريات') }}</span>
                    <span class="text-[9px] text-[#1F2E4A] font-bold">{{ t('محطة') }}</span>
                </a>
                <a href="{{ route('erp.invoices.editor', ['type' => 'return_sale']) }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• مردودات المبيعات') }}</span>
                    <span class="text-[9px] text-rose-600 font-bold">{{ t('محطة') }}</span>
                </a>
                <a href="{{ route('erp.invoices.editor', ['type' => 'return_purchase']) }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• مردودات المشتريات') }}</span>
                    <span class="text-[9px] text-rose-600 font-bold">{{ t('محطة') }}</span>
                </a>
                <a href="{{ route('erp.invoices.editor', ['type' => 'sale']) }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• عرض سعر رسمي') }}</a>
                @if($hasMod('pos'))
                    <a href="{{ route('erp.pos') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• المبيعات المباشرة (POS)') }}</a>
                @endif
            </div>
        </div>

        @if($hasMod('inventory'))
        <!-- Card 2: الإرساليات والطلبيات -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('2. الإرساليات والطلبيات') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-gray-100 text-gray-600">{{ t('لوجستي') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <a href="{{ route('erp.dispatches') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• إرسالية مبيعات') }}</span>
                    <span class="text-[9px] text-[#1F2E4A] font-bold">{{ t('إرسال') }}</span>
                </a>
                <a href="{{ route('erp.dispatches') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• إرسالية مشتريات') }}</span>
                    <span class="text-[9px] text-gray-400">{{ t('توريد') }}</span>
                </a>
                <a href="{{ route('erp.dispatches') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• طلبية مبيعات (حجز)') }}</a>
                <a href="{{ route('erp.dispatches') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• طلبية مشتريات') }}</a>
                <a href="{{ route('erp.transfers') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• إرسالية داخلية (تحويل)') }}</a>
                <a href="{{ route('erp.landed_costs') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• طلبية استيراد') }}</a>
            </div>
        </div>
        @endif

        <!-- Card 3: السندات المحاسبية -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('3. السندات المحاسبية') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-[#1F2E4A]/10 text-[#1F2E4A]">{{ t('مالية') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <a href="{{ route('erp.vouchers.editor', ['type' => 'receipt']) }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• سند قبض مالي') }}</span>
                    <span class="text-[9px] text-emerald-600 font-bold">{{ t('وارد') }}</span>
                </a>
                <a href="{{ route('erp.vouchers.payment_editor') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• سند صرف ودفع') }}</span>
                    <span class="text-[9px] text-emerald-600 font-bold">{{ t('محطة صادر') }}</span>
                </a>
                <a href="{{ route('erp.vouchers.editor', ['type' => 'payment']) }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• سند دفع موردين') }}</span>
                    <span class="text-[9px] text-gray-400">{{ t('دفع') }}</span>
                </a>
                <a href="{{ route('erp.journals.editor') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• سند قيد يومية مزدوج') }}</span>
                    <span class="text-[9px] text-[#1F2E4A] font-bold">{{ t('توازن') }}</span>
                </a>
                <a href="{{ route('erp.vouchers.installments') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• سند الأقساط') }}</a>
                <a href="{{ route('erp.vouchers') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• تسديد الفواتير الآلي') }}</a>
            </div>
        </div>

        <!-- Card 4: البنوك والشيكات -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('4. البنوك والشيكات') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-gray-100 text-gray-600">{{ t('محفظة') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <a href="{{ route('erp.cheques') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• عمليات الشيكات الصادرة') }}</span>
                    <span class="text-[9px] text-[#1F2E4A] font-bold">{{ t('شيكات') }}</span>
                </a>
                <a href="{{ route('erp.cheques') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• عمليات الشيكات الواردة') }}</span>
                    <span class="text-[9px] text-gray-400">{{ t('تحصيل') }}</span>
                </a>
                <a href="{{ route('erp.cheques') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• عمليات البنوك والتحويلات') }}</a>
                <a href="{{ route('erp.cheques') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• أرشيف الشيكات') }}</a>
                <a href="{{ route('erp.cheques') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• إخفاء وإظهار الشيكات') }}</a>
                <a href="{{ route('erp.cheques') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• دفتر الشيكات المطبوعة') }}</a>
            </div>
        </div>

        @if($hasMod('inventory'))
        <!-- Card 5: ضبط المخزون -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('5. ضبط المخزون') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-gray-100 text-gray-600">{{ t('مستودع') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <a href="{{ route('erp.stock_count') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• مطابقة الجرد والتسوية') }}</span>
                    <span class="text-[9px] text-emerald-600 font-bold">{{ t('جرد') }}</span>
                </a>
                <a href="{{ route('erp.products') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• سند إدخال بضاعة') }}</a>
                <a href="{{ route('erp.products') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• سند إخراج بضاعة') }}</a>
                <a href="{{ route('erp.products') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• سند استعمال داخلي') }}</a>
                <a href="{{ route('erp.products') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• سند إتلاف بضاعة') }}</a>
                <a href="{{ route('erp.products') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• بضائع تحت الحد الأدنى') }}</a>
            </div>
        </div>
        @endif

        <!-- Card 6: سندات أخرى -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('6. سندات أخرى') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-gray-100 text-gray-600">{{ t('عمليات') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <a href="{{ route('erp.invoices') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• الترحيل الآلي للحركات') }}</a>
                <a href="{{ route('erp.invoices') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• الطباعة الآلية') }}</a>
                <a href="{{ route('erp.customizer') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• تعديل دفتر السندات') }}</a>
                @if($hasMod('inventory'))
                    <a href="{{ route('erp.reports.expiry') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• سند تعديل تواريخ الصلاحية والـ Batch') }}</a>
                    <a href="{{ route('erp.serials') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• سند تعديل السيريال والقياسات') }}</a>
                @endif
            </div>
        </div>

        <!-- Card 7: الإشعارات -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('7. الإشعارات') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-gray-100 text-gray-600">{{ t('تسوية') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <a href="{{ route('erp.vouchers.editor', ['type' => 'receipt']) }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• إشعار دائن / خصم لعميل') }}</span>
                    <span class="text-[9px] text-[#1F2E4A] font-bold">{{ t('دائن') }}</span>
                </a>
                <a href="{{ route('erp.vouchers.editor', ['type' => 'payment']) }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• إشعار مدين / خصم من عميل') }}</span>
                    <span class="text-[9px] text-gray-400">{{ t('مدين') }}</span>
                </a>
            </div>
        </div>

        <!-- Card 8: التحويل -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('8. التحويل') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-gray-100 text-gray-600">{{ t('صناديق') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <a href="{{ route('erp.journals.editor') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• سند من صندوق إلى صندوق') }}</span>
                    <span class="text-[9px] text-[#1F2E4A] font-bold">{{ t('مناقلة') }}</span>
                </a>
                <a href="{{ route('erp.journals.editor') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• سند تحويل عملة وصرف') }}</a>
            </div>
        </div>

        @if($hasMod('projects'))
        <!-- Card 9: الصيانة -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('9. الصيانة') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-gray-100 text-gray-600">{{ t('خدمات') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <a href="{{ route('erp.field_service') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• سند استلام جهاز للصيانة') }}</a>
                <a href="{{ route('erp.field_service') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• سند الصيانة وقطع الغيار') }}</a>
                <a href="{{ route('erp.field_service') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• سند تسليم الجهاز') }}</a>
            </div>
        </div>

        <!-- Card 10: اتفاقية تأجير -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('10. اتفاقية تأجير') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-gray-100 text-gray-600">{{ t('عقود') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <a href="{{ route('erp.invoices.editor', ['type' => 'sale']) }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• إنشاء عقد واتفاقية تأجير') }}</a>
                <a href="{{ route('erp.invoices') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• متابعة أقساط الإيجار الدورية') }}</a>
            </div>
        </div>

        <!-- Card 11: سند إنتاج -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('11. سند إنتاج') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-gray-100 text-gray-600">{{ t('تصنيع') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <a href="{{ route('erp.manufacturing') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• سند إنتاج وتجميع أصناف') }}</a>
                <a href="{{ route('erp.manufacturing.bom') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• شجرة مكونات المادة (BOM)') }}</a>
            </div>
        </div>
        @endif

        <!-- Card 12: الفوترة الآلية -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('12. الفوترة الآلية') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-gray-100 text-gray-600">{{ t('أوتوميشن') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <a href="{{ route('erp.invoices') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• الفوترة الدورية المجدولة') }}</span>
                    <span class="text-[9px] text-[#1F2E4A] font-bold">{{ t('آلي') }}</span>
                </a>
                <a href="{{ route('erp.import') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• استيراد الفواتير من ملف Excel') }}</a>
            </div>
        </div>

    </div>

</div>
@endsection

