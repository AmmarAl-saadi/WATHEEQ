@extends('layouts.app')

@section('title', t('النسخ الاحتياطي ونقل البيانات | وثيق ERP'))

@section('content')
@php $isEn = app()->getLocale() === 'en'; @endphp
<div class="max-w-5xl mx-auto space-y-6" dir="{{ $isEn ? 'ltr' : 'rtl' }}" style="font-family: 'Plus Jakarta Sans', 'Cairo', sans-serif;">

    <!-- Header Card -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-6 py-5 bg-[#1F2E4A] text-white flex flex-wrap justify-between items-center gap-4">
            <div class="space-y-1">
                <div class="text-[11px] font-bold text-slate-300">{{ t('بيانات شركتك خاصة ومحمية بالكامل') }}</div>
                <h1 class="text-xl font-black text-white">{{ t('النسخ الاحتياطي ونقل البيانات') }}</h1>
                <p class="text-xs text-slate-200">{{ t('احفظ نسخة كاملة من بيانات شركتك على جهازك، أو استعدها في أي وقت بسهولة وأمان.') }}</p>
            </div>
            @if(!empty($isPlatformAdmin))
                <a href="{{ route('erp.admin.backup_download', ['scope' => 'full']) }}" data-no-instant class="px-4 py-2.5 bg-white text-[#1F2E4A] hover:bg-slate-100 rounded-xl text-xs font-black transition whitespace-nowrap">
                    {{ t('نسخة شاملة للنظام') }}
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

    <!-- Main Two Cards: Equal Height, Plain Business Language, Zero Icons -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 items-stretch">
        <!-- Export Card -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 flex flex-col justify-between gap-6">
            <div class="space-y-2.5 text-start">
                <div class="text-[11px] font-bold text-emerald-700">{{ t('الخطوة الأولى') }}</div>
                <h2 class="text-base font-black text-slate-900">{{ t('تنزيل نسخة احتياطية') }}</h2>
                <p class="text-xs text-slate-600 leading-relaxed">
                    {{ t('ينزّل نسخة كاملة من بيانات شركة') }} <strong class="text-slate-900">{{ $tenant->name ?? '' }}</strong> {{ t('فقط (الحسابات، القيود، الفواتير، الأصناف، العملاء، الموردين، الموظفين والإعدادات) لحفظها بأمان على جهازك.') }}
                </p>
            </div>
            <a href="{{ route('erp.company.backup.export') }}" data-no-instant class="block w-full text-center py-3 px-4 bg-[#1F2E4A] hover:bg-slate-800 text-white font-black text-xs rounded-xl transition">
                {{ t('تنزيل النسخة الاحتياطية') }}
            </a>
        </div>

        <!-- Restore Card -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 flex flex-col justify-between gap-6">
            <div class="space-y-2.5 text-start">
                <div class="text-[11px] font-bold text-amber-700">{{ t('الخطوة الثانية') }}</div>
                <h2 class="text-base font-black text-slate-900">{{ t('استعادة نسخة احتياطية') }}</h2>
                <p class="text-xs text-slate-600 leading-relaxed">
                    {{ t('إذا كانت لديك نسخة احتياطية محفوظة مسبقاً على جهازك، اختر الملف هنا لاسترجاع جميع بيانات شركتك مباشرة.') }}
                </p>
            </div>
            <form method="POST" action="{{ route('erp.company.backup.restore') }}" enctype="multipart/form-data" class="space-y-3" onsubmit="return confirm('{{ t('تنبيه: سيتم استبدال بيانات شركتك الحالية بالبيانات الموجودة داخل ملف النسخة الاحتياطية. هل تريد المتابعة؟') }}')">
                @csrf
                <input type="file" name="backup_file" accept=".json,.watheeq.json" required class="w-full text-xs p-2.5 border border-slate-300 rounded-xl bg-slate-50 text-slate-700">
                <button type="submit" class="w-full py-3 px-4 bg-slate-900 hover:bg-slate-800 text-white font-black text-xs rounded-xl transition">
                    {{ t('استعادة بيانات الشركة') }}
                </button>
            </form>
        </div>
    </div>

    <!-- Import From Other Systems / Excel -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 flex flex-wrap justify-between items-center gap-4">
        <div class="space-y-1 max-w-2xl text-start">
            <div class="text-[11px] font-bold text-[#1F2E4A]">{{ t('استيراد بيانات من برامج أخرى') }}</div>
            <h3 class="text-base font-black text-slate-900">{{ t('رفع ملفات إكسل وجداول حساباتي') }}</h3>
            <p class="text-xs text-slate-600 leading-relaxed">{{ t('إذا كانت بياناتك في جداول إكسل أو برنامج آخر مثل حساباتي (الأصناف، فواتير المبيعات، العملاء، الموردين، الموظفين، الحسابات)، يمكنك رفعها كلها هنا مرة واحدة بسهولة.') }}</p>
        </div>
        <a href="{{ route('erp.import') }}" class="px-6 py-3 bg-[#1F2E4A] hover:bg-slate-800 text-white rounded-xl text-xs font-black transition whitespace-nowrap">
            {{ t('رفع واستيراد البيانات') }}
        </a>
    </div>
</div>
@endsection
