@extends('layouts.app')

@section('title', 'تعريفات النظام الشاملة | وثيق ERP')

@section('content')
<div class="space-y-6" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

    <!-- Header & Action Bar -->
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
        <div>
            <div class="flex items-center gap-2">
                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A] border border-[#1F2E4A]/20">{{ t('القواعد والبيانات الأساسية') }}</span>
                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A] border border-[#1F2E4A]/20">{{ t('منظومة وثيق') }}</span>
            </div>
            <h1 class="text-xl font-black text-gray-900 mt-1">{{ t('التعريفات العامة والإعدادات التشغيلية') }}</h1>
            <p class="text-xs text-gray-500">{{ t('البطاقات التعريفية، المخزون، العملاء، البنوك، شجرة الحسابات ومراكز التكلفة') }}</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('erp.price_adjustment.editor') }}" class="px-4 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-xl text-xs font-bold transition shadow-sm">
                {{ t('+ سند تعديل أسعار البيع') }}
            </a>
            <a href="{{ route('erp.customizer') }}" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl text-xs font-bold transition border">
                {{ t('تخصيص المصطلحات والشركة') }}
            </a>
        </div>
    </div>

    <!-- 11 Master Cards Grid (مطابقة تماماً لفيديو وثيق الأصلي Frame 15) -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">

        <!-- Card 1: تعريفات -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('1. تعريفات') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-gray-100 text-gray-600">{{ t('أساسي') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <a href="{{ route('erp.customizer') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• معلومات الشركة') }}</span>
                    <span class="text-[9px] text-[#1F2E4A] font-bold">{{ t('إعداد') }}</span>
                </a>
                <a href="{{ route('erp.phonebook') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• دليل الهاتف') }}</span>
                    <span class="text-[9px] text-gray-400">{{ t('سريع') }}</span>
                </a>
                <a href="{{ route('erp.notepad') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• المفكرة') }}</span>
                    <span class="text-[9px] text-gray-400">{{ t('مهام') }}</span>
                </a>
                <a href="{{ route('erp.currencies') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• العملات وأسعار الصرف') }}</span>
                    <span class="text-[9px] text-[#1F2E4A] font-bold">{{ t('صرف') }}</span>
                </a>
                <a href="{{ route('erp.accounts') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• الحالات والمراحل') }}</a>
                <a href="{{ route('erp.accounts') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• الأرصدة الافتتاحية') }}</a>
                <a href="{{ route('erp.accounts') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• رأس المال والشركاء') }}</a>
                <a href="{{ route('erp.customizer') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• المصطلحات ودفتر السندات') }}</a>
            </div>
        </div>

        <!-- Card 2: المخزون -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('2. المخزون') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-[#1F2E4A]/10 text-[#1F2E4A]">{{ t('مستودعات') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <a href="{{ route('erp.products') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• بطاقة الأصناف') }}</span>
                    <span class="text-[9px] text-[#1F2E4A] font-bold">{{ t('الأصناف') }}</span>
                </a>
                <a href="{{ route('erp.price_lists') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• فئات سعر البيع') }}</span>
                    <span class="text-[9px] text-[#1F2E4A] font-bold">{{ t('تسعير') }}</span>
                </a>
                <a href="{{ route('erp.stock_count') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• مطابقة الجرد') }}</span>
                    <span class="text-[9px] text-emerald-600 font-bold">{{ t('جرد فعلي') }}</span>
                </a>
                <a href="{{ route('erp.price_adjustment.editor') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• سند تعديل أسعار البيع') }}</span>
                    <span class="text-[9px] text-amber-600 font-bold">{{ t('محطة عمل') }}</span>
                </a>
                <a href="{{ route('erp.transfers') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• إرسالية مناقلة بين المخازن') }}</span>
                    <span class="text-[9px] text-[#1F2E4A] font-bold">{{ t('تحويل') }}</span>
                </a>
                <a href="{{ route('erp.manufacturing') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• سند إنتاج وتصنيع') }}</span>
                    <span class="text-[9px] text-emerald-700 font-bold">{{ t('تصنيع') }}</span>
                </a>
                <a href="{{ route('erp.products') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• إعدادات المخزون') }}</a>
                <a href="{{ route('erp.products') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• أرصدة المخزون الابتدائية') }}</a>
                <a href="{{ route('erp.products') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• تعديل أسعار التكلفة للقيم صفر') }}</a>
            </div>
        </div>

        <!-- Card 3: العملاء -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('3. العملاء والموردين') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-gray-100 text-gray-600">{{ t('ذمم') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <a href="{{ route('erp.contacts') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• بطاقة العملاء والموردين') }}</span>
                    <span class="text-[9px] text-[#1F2E4A] font-bold">{{ t('دليل') }}</span>
                </a>
                <a href="{{ route('erp.contacts.editor') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• إضافة عميل / مورد جديد') }}</span>
                    <span class="text-[9px] text-emerald-600 font-bold">{{ t('بطاقة') }}</span>
                </a>
                <a href="{{ route('erp.contacts') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• تصنيف ومستويات العملاء') }}</a>
                <a href="{{ route('erp.contacts') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• أنواع البطاقات والخصومات') }}</a>
                <a href="{{ route('erp.contacts') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• أرصدة العملاء الابتدائية') }}</a>
                <a href="{{ route('erp.contacts') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• تعديل وتجميد أرصدة العملاء') }}</a>
            </div>
        </div>

        <!-- Card 4: البنوك -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('4. البنوك وطرق التسديد') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-gray-100 text-gray-600">{{ t('مالي') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <a href="{{ route('erp.cheques') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• الحسابات البنكية والشخصية') }}</span>
                    <span class="text-[9px] text-[#1F2E4A] font-bold">{{ t('بنوك') }}</span>
                </a>
                <a href="{{ route('erp.cheques') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• فروع البنوك المعتمدة') }}</span>
                    <span class="text-[9px] text-gray-400">{{ t('فروع') }}</span>
                </a>
                <a href="{{ route('erp.vouchers') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• طرق التسديد والتحصيل') }}</a>
                <a href="{{ route('erp.cheques') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• أرصدة الحسابات الشخصية') }}</a>
            </div>
        </div>

        <!-- Card 5: المصاريف / الخدمات -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('5. المصاريف / الخدمات') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-gray-100 text-gray-600">{{ t('تشغيل') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <a href="{{ route('erp.expenses') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• بطاقة المصاريف الرئيسية') }}</span>
                    <span class="text-[9px] text-[#1F2E4A] font-bold">{{ t('مصاريف') }}</span>
                </a>
                <a href="{{ route('erp.vouchers.payment_editor') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• سند صرف مصروفات') }}</span>
                    <span class="text-[9px] text-emerald-600 font-bold">{{ t('صرف') }}</span>
                </a>
                <a href="{{ route('erp.expenses') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• احتساب مصاريف مدفوعة مقدماً') }}</a>
                <a href="{{ route('erp.products') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• تعريف الخدمات والأجور') }}</a>
            </div>
        </div>

        <!-- Card 6: شجرة الحسابات -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('6. شجرة الحسابات') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-gray-100 text-gray-600">{{ t('أستاذ عام') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <a href="{{ route('erp.accounts') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• دليل الحسابات الشجري') }}</span>
                    <span class="text-[9px] text-[#1F2E4A] font-bold">{{ t('عرض') }}</span>
                </a>
                <a href="{{ route('erp.journals.editor') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• سند قيد يومية مزدوج') }}</span>
                    <span class="text-[9px] text-emerald-600 font-bold">{{ t('محطة') }}</span>
                </a>
                <a href="{{ route('erp.accounts') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• حسابات أصول ميزانية أخرى') }}</a>
                <a href="{{ route('erp.accounts') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• حسابات خصوم ميزانية أخرى') }}</a>
                <a href="{{ route('erp.accounts') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• حسابات قائمة الدخل') }}</a>
            </div>
        </div>

        <!-- Card 7: مراكز التكلفة -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('7. مراكز التكلفة') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-gray-100 text-gray-600">{{ t('فروع') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <a href="{{ route('erp.accounts') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• بطاقة مراكز التكلفة') }}</span>
                    <span class="text-[9px] text-[#1F2E4A] font-bold">{{ t('فروع') }}</span>
                </a>
                <a href="{{ route('erp.accounts') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• توزيع نسب التكاليف بالمشاريع') }}</a>
            </div>
        </div>

        <!-- Card 8: الصناديق النقدية -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('8. الصناديق النقدية') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-gray-100 text-gray-600">{{ t('سيولة') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <a href="{{ route('erp.vouchers') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• تعريف الصناديق والخزائن') }}</span>
                    <span class="text-[9px] text-[#1F2E4A] font-bold">{{ t('صناديق') }}</span>
                </a>
                <a href="{{ route('erp.pos.shifts') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• تسليم واستلام عهد الكاش') }}</span>
                    <span class="text-[9px] text-amber-600 font-bold">{{ t('ورديات') }}</span>
                </a>
            </div>
        </div>

        <!-- Card 9: الأصول الثابتة -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('9. الأصول الثابتة') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-gray-100 text-gray-600">{{ t('إهلاك') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <a href="{{ route('erp.fixed_assets') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• بطاقة الأصول الثابتة') }}</span>
                    <span class="text-[9px] text-[#1F2E4A] font-bold">{{ t('أصول') }}</span>
                </a>
                <a href="{{ route('erp.fixed_assets') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• احتساب الإهلاك التراكمي والقيمة الدفترية') }}</a>
            </div>
        </div>

        <!-- Card 10: العناوين والمناطق -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('10. العناوين والمناطق') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-gray-100 text-gray-600">{{ t('لوجستي') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <a href="{{ route('erp.contacts') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• المحافظات والمدن') }}</span>
                    <span class="text-[9px] text-gray-400">{{ t('مناطق') }}</span>
                </a>
                <a href="{{ route('erp.dispatches') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• خطوط سير مناديب التوزيع') }}</a>
            </div>
        </div>

        <!-- Card 11: معالجة الاستيراد -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('11. معالجة الاستيراد') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-gray-100 text-gray-600">{{ t('جمارك') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <a href="{{ route('erp.invoices.editor', ['type' => 'purchase']) }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• طلبية استيراد وشحن') }}</span>
                    <span class="text-[9px] text-[#1F2E4A] font-bold">{{ t('شحن') }}</span>
                </a>
                <a href="{{ route('erp.landed_costs') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• توزيع الرسوم الجمركية على التكلفة') }}</a>
            </div>
        </div>

    </div>

</div>
@endsection

