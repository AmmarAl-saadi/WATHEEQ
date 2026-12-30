@extends('layouts.app')

@section('title', t('استيراد البيانات') . ' | وثيق ERP')

@section('content')
@php $isEn = app()->getLocale() === 'en'; @endphp
<div class="max-w-4xl mx-auto space-y-6 text-xs" dir="{{ $isEn ? 'ltr' : 'rtl' }}" style="font-family: 'Plus Jakarta Sans', 'Cairo', sans-serif;">
    <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
        <div class="px-6 py-5 bg-[#1F2E4A] text-white">
            <h1 class="text-xl font-black text-white">{{ t('استيراد البيانات') }}</h1>
            <p class="text-xs text-slate-200 mt-1">{{ t('ارفع ملفات إكسل أو حساباتي (الأصناف، فواتير المبيعات، العملاء، الموردين، الموظفين، الحسابات) دفعة واحدة وسيتم فرزها واستيرادها تلقائياً.') }}</p>
        </div>

        <div class="p-6 space-y-5">
            @if(session('status'))
                <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 text-xs font-bold space-y-3">
                    <div>{{ session('status') }}</div>
                    @if(is_array(session('import_summaries')) && count(session('import_summaries')) > 0)
                        <ul class="list-disc list-inside text-[11px] font-medium text-emerald-900 space-y-1">
                            @foreach(session('import_summaries') as $summaryLine)
                                <li>{{ $summaryLine }}</li>
                            @endforeach
                        </ul>
                    @endif
                    <div class="flex flex-wrap gap-2 pt-1">
                        <a href="/invoices" class="px-3.5 py-2 bg-emerald-800 hover:bg-emerald-900 text-white rounded-lg text-[11px] font-bold transition">{{ t('عرض فواتير المبيعات') }}</a>
                        <a href="/products" class="px-3.5 py-2 bg-[#1F2E4A] hover:bg-slate-800 text-white rounded-lg text-[11px] font-bold transition">{{ t('عرض الأصناف والمخزون') }}</a>
                        <a href="/contacts" class="px-3.5 py-2 bg-slate-700 hover:bg-slate-800 text-white rounded-lg text-[11px] font-bold transition">{{ t('عرض العملاء والموردين') }}</a>
                    </div>
                </div>
            @endif
            @if(session('error'))
                <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-bold">
                    {{ session('error') }}
                </div>
            @endif

            <form action="{{ route('erp.import.store') }}" method="POST" enctype="multipart/form-data" class="space-y-5">
                @csrf
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-[#1F2E4A] mb-1.5">{{ t('نوع البيانات') }}</label>
                        <select name="target" id="importTargetSelect" class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-xs font-bold bg-slate-50 focus:outline-none focus:ring-1 focus:ring-[#1F2E4A]">
                            <option value="auto" @selected($target === 'auto')>{{ t('تعرّف تلقائي ذكي (ملف واحد أو عدة ملفات معاً)') }}</option>
                            <option value="sales_invoices" @selected($target === 'sales_invoices')>{{ t('فواتير المبيعات (المحاسبة والعملاء)') }}</option>
                            <option value="item_movements" @selected($target === 'item_movements')>{{ t('حركات الأصناف (استخراج الأصناف والرصيد)') }}</option>
                            <option value="products" @selected($target === 'products')>{{ t('الأصناف والمخزون') }}</option>
                            <option value="customers" @selected($target === 'customers')>{{ t('العملاء') }}</option>
                            <option value="suppliers" @selected($target === 'suppliers')>{{ t('الموردين') }}</option>
                            <option value="accounts" @selected($target === 'accounts')>{{ t('شجرة الحسابات') }}</option>
                            <option value="employees" @selected($target === 'employees')>{{ t('الموظفين') }}</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-[#1F2E4A] mb-1.5">{{ t('اختر ملفاً أو عدة ملفات') }}</label>
                        <input type="file" name="files[]" multiple accept=".xlsx,.xls,.csv,.txt,.docx,.pdf,.json" required class="w-full text-xs text-slate-700 border border-slate-300 rounded-xl p-2 bg-slate-50">
                    </div>
                </div>

                <div class="flex flex-wrap justify-between items-center gap-3 pt-2 border-t border-slate-100">
                    <a href="{{ route('erp.company.backup') }}" class="text-xs font-bold text-slate-600 hover:text-[#1F2E4A]">{{ t('العودة إلى النسخ الاحتياطي') }}</a>
                    <button type="submit" class="px-8 py-3 rounded-xl bg-[#1F2E4A] text-white text-xs font-black hover:bg-slate-800 transition">
                        {{ t('استيراد الآن') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
