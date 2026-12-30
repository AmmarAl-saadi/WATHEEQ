@extends('layouts.app')

@section('title', t('نسختي الاحتياطية ونقل البيانات | وثيق ERP'))

@section('content')
@php $isEn = app()->getLocale() === 'en'; @endphp
<div class="max-w-5xl mx-auto space-y-6" dir="{{ $isEn ? 'ltr' : 'rtl' }}" style="font-family: 'Plus Jakarta Sans', 'Cairo', sans-serif;">

    <!-- Header Card -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-6 py-5 bg-[#1F2E4A] text-white flex flex-wrap justify-between items-center gap-4">
            <div class="space-y-1">
                <div class="text-[11px] font-bold tracking-wide text-slate-300 uppercase">{{ t('نسخ احتياطي معزول لشركتك فقط') }}</div>
                <h1 class="text-xl font-black text-white">{{ t('تصدير واستيراد بيانات شركتك (Portable Backup & Restore)') }}</h1>
                <p class="text-xs text-slate-200">{{ t('احفظ نسخة كاملة ومشفرة التوقيع (SHA-256) لبيانات شركتك فقط، وانقلها بضغطة زر إلى أي جهاز أو خادم آخر') }}</p>
            </div>
            @if(!empty($isPlatformAdmin))
                <a href="{{ route('erp.admin.backup_download', ['scope' => 'full']) }}" data-no-instant class="px-4 py-2.5 bg-white text-[#1F2E4A] hover:bg-slate-100 rounded-xl text-xs font-black transition whitespace-nowrap">
                    {{ t(' نسخة كاملة للخادم (SQL — Platform Admin)') }}
                </a>
            @endif
        </div>

        <!-- Current Company Data Summary -->
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 divide-y sm:divide-y-0 sm:divide-x {{ $isEn ? '' : 'sm:divide-x-reverse' }} divide-slate-200 bg-slate-50/70">
            <div class="p-4 text-center">
                <div class="text-[11px] text-slate-500 font-bold">{{ t('الحسابات') }}</div>
                <div class="text-2xl font-black text-[#1F2E4A] mt-0.5 tabular-nums">{{ $stats['accounts'] }}</div>
            </div>
            <div class="p-4 text-center">
                <div class="text-[11px] text-slate-500 font-bold">{{ t('القيود') }}</div>
                <div class="text-2xl font-black text-[#1F2E4A] mt-0.5 tabular-nums">{{ $stats['journals'] }}</div>
            </div>
            <div class="p-4 text-center">
                <div class="text-[11px] text-slate-500 font-bold">{{ t('الفواتير') }}</div>
                <div class="text-2xl font-black text-[#1F2E4A] mt-0.5 tabular-nums">{{ $stats['invoices'] }}</div>
            </div>
            <div class="p-4 text-center">
                <div class="text-[11px] text-slate-500 font-bold">{{ t('الأصناف') }}</div>
                <div class="text-2xl font-black text-[#1F2E4A] mt-0.5 tabular-nums">{{ $stats['products'] }}</div>
            </div>
            <div class="p-4 text-center">
                <div class="text-[11px] text-slate-500 font-bold">{{ t('العملاء/الموردون') }}</div>
                <div class="text-2xl font-black text-[#1F2E4A] mt-0.5 tabular-nums">{{ $stats['contacts'] }}</div>
            </div>
            <div class="p-4 text-center">
                <div class="text-[11px] text-slate-500 font-bold">{{ t('الموظفون') }}</div>
                <div class="text-2xl font-black text-[#1F2E4A] mt-0.5 tabular-nums">{{ $stats['employees'] }}</div>
            </div>
        </div>
    </div>

    <!-- Main Two Cards: Equal Height, Clean Borders, Zero Icons -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 items-stretch">
        <!-- Export Card -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 flex flex-col justify-between gap-6">
            <div class="space-y-2.5 text-start">
                <div class="text-[11px] font-bold text-emerald-700 uppercase tracking-wide">01 — EXPORT</div>
                <h2 class="text-base font-black text-slate-900">{{ t('1. تنزيل نسختي الاحتياطية (تصدير)') }}</h2>
                <p class="text-xs text-slate-600 leading-relaxed">
                    {{ t('يُصدر هذا الملف بيانات شركة') }} <strong class="text-slate-900">{{ $tenant->name ?? '' }}</strong> {{ t('فقط (الحسابات، القيود، الفواتير، المخزون، العملاء، الرواتب، والإعدادات) بصيغة .watheeq.json موثّقة ببصمة SHA-256 — دون أي بيانات لشركات أخرى.') }}
                </p>
            </div>
            <a href="{{ route('erp.company.backup.export') }}" data-no-instant class="block w-full text-center py-3 px-4 bg-[#1F2E4A] hover:bg-slate-800 text-white font-black text-xs rounded-xl transition">
                {{ t(' تنزيل نسخة بيانات شركتي الآن (.watheeq.json)') }}
            </a>
        </div>

        <!-- Import / Restore Card -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 flex flex-col justify-between gap-6">
            <div class="space-y-2.5 text-start">
                <div class="text-[11px] font-bold text-amber-700 uppercase tracking-wide">02 — RESTORE</div>
                <h2 class="text-base font-black text-slate-900">{{ t('2. استيراد واستعادة نسخة احتياطية') }}</h2>
                <p class="text-xs text-slate-600 leading-relaxed">
                    {{ t('هل انتقلت إلى جهاز جديد أو تريد استرجاع بياناتك السابقة؟ ارفع ملف .watheeq.json هنا وسيتم استعادة كامل بيانات شركتك آلياً وبشكل فوري.') }}
                </p>
            </div>
            <form method="POST" action="{{ route('erp.company.backup.restore') }}" enctype="multipart/form-data" class="space-y-3" onsubmit="return confirm('{{ t('تنبيه: سيتم استبدال بيانات شركتك الحالية بالبيانات الموجودة داخل ملف النسخة الاحتياطية. هل تريد المتابعة؟') }}')">
                @csrf
                <input type="file" name="backup_file" accept=".json,.watheeq.json" required class="w-full text-xs p-2.5 border border-slate-300 rounded-xl bg-slate-50 text-slate-700">
                <button type="submit" class="w-full py-3 px-4 bg-slate-900 hover:bg-slate-800 text-white font-black text-xs rounded-xl transition">
                    {{ t(' استيراد واستعادة بيانات شركتي') }}
                </button>
            </form>
        </div>
    </div>

    <!-- Universal Multi-Format Importer Callout -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 flex flex-wrap justify-between items-center gap-4">
        <div class="space-y-1 max-w-2xl text-start">
            <div class="text-[11px] font-bold text-[#1F2E4A] uppercase tracking-wide">03 — UNIVERSAL IMPORTER</div>
            <h3 class="text-base font-black text-slate-900">{{ t('استيراد ملفات Excel / XLS / CSV / حساباتي (كل الأنواع)') }}</h3>
            <p class="text-xs text-slate-600 leading-relaxed">{{ t('صفحة النسخ الاحتياطي أعلاه خاصة بملف .watheeq.json الكامل. لاستيراد ملفات Excel أو .xls من حساباتي (حركات الأصناف، فواتير المبيعات، العملاء، الموردين، الحسابات) بضغطة واحدة، استخدم المستورد الذكي.') }}</p>
        </div>
        <a href="{{ route('erp.import') }}" class="px-6 py-3 bg-[#1F2E4A] hover:bg-slate-800 text-white rounded-xl text-xs font-black transition whitespace-nowrap">
            {{ t('افتح المستورد الذكي (كل الملفات)') }}
        </a>
    </div>
</div>
@endsection
