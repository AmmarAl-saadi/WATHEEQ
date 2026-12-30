@extends('layouts.app')

@section('title', t('نسختي الاحتياطية ونقل البيانات | وثيق ERP'))

@section('content')
<div class="max-w-4xl mx-auto space-y-6" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm flex flex-wrap justify-between items-center gap-4">
        <div>
            <span class="px-2.5 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A] text-white">{{ t('نسخ احتياطي معزول لشركتك فقط') }}</span>
            <h1 class="text-xl font-black text-gray-900 mt-1.5">{{ t('تصدير واستيراد بيانات شركتك (Portable Backup & Restore)') }}</h1>
            <p class="text-xs text-gray-500 mt-0.5">{{ t('احفظ نسخة كاملة ومشفرة التوقيع (SHA-256) لبيانات شركتك فقط، وانقلها بضغطة زر إلى أي جهاز أو خادم آخر') }}</p>
        </div>
        @if(!empty($isPlatformAdmin))
            <a href="{{ route('erp.admin.backup_download', ['scope' => 'full']) }}" data-no-instant class="inline-flex items-center gap-1.5 px-4 py-2 bg-sky-700 hover:bg-sky-800 text-white rounded-xl text-xs font-bold shadow-sm transition">
                <i class="bi bi-database-down"></i>
                <span>{{ t(' نسخة كاملة للخادم (SQL — Platform Admin)') }}</span>
            </a>
        @endif
    </div>

    <!-- Current Company Data Summary -->
    <div class="grid grid-cols-2 sm:grid-cols-6 gap-3 text-center">
        <div class="bg-white p-3 rounded-xl border border-gray-200">
            <div class="text-[11px] text-gray-500 font-bold">{{ t('الحسابات') }}</div>
            <div class="text-lg font-black text-[#1F2E4A] font-mono">{{ $stats['accounts'] }}</div>
        </div>
        <div class="bg-white p-3 rounded-xl border border-gray-200">
            <div class="text-[11px] text-gray-500 font-bold">{{ t('القيود') }}</div>
            <div class="text-lg font-black text-[#1F2E4A] font-mono">{{ $stats['journals'] }}</div>
        </div>
        <div class="bg-white p-3 rounded-xl border border-gray-200">
            <div class="text-[11px] text-gray-500 font-bold">{{ t('الفواتير') }}</div>
            <div class="text-lg font-black text-[#1F2E4A] font-mono">{{ $stats['invoices'] }}</div>
        </div>
        <div class="bg-white p-3 rounded-xl border border-gray-200">
            <div class="text-[11px] text-gray-500 font-bold">{{ t('الأصناف') }}</div>
            <div class="text-lg font-black text-[#1F2E4A] font-mono">{{ $stats['products'] }}</div>
        </div>
        <div class="bg-white p-3 rounded-xl border border-gray-200">
            <div class="text-[11px] text-gray-500 font-bold">{{ t('العملاء/الموردون') }}</div>
            <div class="text-lg font-black text-[#1F2E4A] font-mono">{{ $stats['contacts'] }}</div>
        </div>
        <div class="bg-white p-3 rounded-xl border border-gray-200">
            <div class="text-[11px] text-gray-500 font-bold">{{ t('الموظفون') }}</div>
            <div class="text-lg font-black text-[#1F2E4A] font-mono">{{ $stats['employees'] }}</div>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <!-- Export Card -->
        <div class="bg-white rounded-2xl border border-emerald-200 shadow-sm p-6 space-y-4 flex flex-col justify-between">
            <div class="space-y-2">
                <div class="w-10 h-10 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 flex items-center justify-center text-lg">
                    <i class="bi bi-cloud-arrow-down"></i>
                </div>
                <h2 class="text-base font-black text-emerald-900">{{ t('1. تنزيل نسختي الاحتياطية (تصدير)') }}</h2>
                <p class="text-xs text-gray-600 leading-relaxed">
                    {{ t('يُصدر هذا الملف بيانات شركة') }} <strong>{{ $tenant->name ?? '' }}</strong> {{ t('فقط (الحسابات، القيود، الفواتير، المخزون، العملاء، الرواتب، والإعدادات) بصيغة .watheeq.json موثّقة ببصمة SHA-256 — دون أي بيانات لشركات أخرى.') }}
                </p>
            </div>
            <a href="{{ route('erp.company.backup.export') }}" data-no-instant class="inline-flex items-center justify-center gap-1.5 w-full text-center py-2.5 px-4 bg-emerald-600 hover:bg-emerald-700 text-white font-black text-xs rounded-xl shadow-sm transition">
                <i class="bi bi-download"></i>
                <span>{{ t(' تنزيل نسخة بيانات شركتي الآن (.watheeq.json)') }}</span>
            </a>
        </div>

        <!-- Import / Restore Card -->
        <div class="bg-white rounded-2xl border border-amber-200 shadow-sm p-6 space-y-4">
            <div class="space-y-2">
                <div class="w-10 h-10 rounded-xl bg-amber-50 border border-amber-200 text-amber-700 flex items-center justify-center text-lg">
                    <i class="bi bi-cloud-arrow-up"></i>
                </div>
                <h2 class="text-base font-black text-amber-900">{{ t('2. استيراد واستعادة نسخة احتياطية') }}</h2>
                <p class="text-xs text-gray-600 leading-relaxed">
                    {{ t('هل انتقلت إلى جهاز جديد أو تريد استرجاع بياناتك السابقة؟ ارفع ملف .watheeq.json هنا وسيتم استعادة كامل بيانات شركتك آلياً وبشكل فوري.') }}
                </p>
            </div>
            <form method="POST" action="{{ route('erp.company.backup.restore') }}" enctype="multipart/form-data" class="space-y-3" onsubmit="return confirm('{{ t('تنبيه: سيتم استبدال بيانات شركتك الحالية بالبيانات الموجودة داخل ملف النسخة الاحتياطية. هل تريد المتابعة؟') }}')">
                @csrf
                <input type="file" name="backup_file" accept=".json,.watheeq.json" required class="w-full text-xs p-2 border border-gray-300 rounded-xl bg-gray-50">
                <button type="submit" class="inline-flex items-center justify-center gap-1.5 w-full py-2.5 px-4 bg-amber-600 hover:bg-amber-700 text-white font-black text-xs rounded-xl shadow-sm transition">
                    <i class="bi bi-upload"></i>
                    <span>{{ t(' استيراد واستعادة بيانات شركتي') }}</span>
                </button>
            </form>
        </div>
    </div>

    <!-- Universal Multi-Format Importer Callout -->
    <div class="bg-[#1F2E4A]/5 border border-[#1F2E4A]/20 rounded-2xl p-5 flex flex-wrap justify-between items-center gap-4">
        <div class="space-y-1">
            <h3 class="text-sm font-black text-[#1F2E4A]">{{ t('استيراد ملفات Excel / XLS / CSV / حساباتي (كل الأنواع)') }}</h3>
            <p class="text-xs text-gray-600">{{ t('صفحة النسخ الاحتياطي أعلاه خاصة بملف .watheeq.json الكامل. لاستيراد ملفات Excel أو .xls من حساباتي (حركات الأصناف، فواتير المبيعات، العملاء، الموردين، الحسابات) بضغطة واحدة، استخدم المستورد الذكي.') }}</p>
        </div>
        <a href="{{ route('erp.import') }}" class="inline-flex items-center gap-1.5 px-5 py-2.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-xl text-xs font-black shadow-sm transition whitespace-nowrap">
            <i class="bi bi-cloud-upload"></i>
            <span>{{ t('افتح المستورد الذكي (كل الملفات)') }}</span>
        </a>
    </div>
</div>
@endsection
