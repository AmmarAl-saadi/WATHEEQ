@extends('layouts.app')

@section('content')
<div class="max-w-3xl mx-auto bg-white rounded-xl shadow-sm border border-gray-200 p-6">
    <h1 class="text-xl font-bold text-[#1F2E4A] mb-1">{{ t('استيراد البيانات') }}</h1>
    <p class="text-sm text-gray-500 mb-6">{{ t('استيراد المنتجات والعملاء والموردين والحسابات والموظفين من ملفات Excel أو CSV أو Word أو PDF أو JSON') }}</p>

    @if(session('status'))
        <div class="mb-4 p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-semibold">
            {{ session('status') }}
        </div>
    @endif

    @if($errors->any())
        <div class="mb-4 p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-sm">
            @foreach($errors->all() as $err)
                <div>{{ $err }}</div>
            @endforeach
        </div>
    @endif

    <form action="{{ route('erp.import.store') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
        @csrf
        <div>
            <label class="block text-sm font-semibold text-gray-700 mb-1">{{ t('وجهة الاستيراد') }}</label>
            <select name="target" class="w-full rounded-lg border-gray-300 text-sm">
                <option value="products" @selected($target === 'products')>{{ t('المنتجات (POS والمخزون)') }}</option>
                <option value="customers" @selected($target === 'customers')>{{ t('العملاء (المبيعات وCRM)') }}</option>
                <option value="suppliers" @selected($target === 'suppliers')>{{ t('الموردين (المشتريات)') }}</option>
                <option value="accounts" @selected($target === 'accounts')>{{ t('شجرة الحسابات (المحاسبة)') }}</option>
                <option value="employees" @selected($target === 'employees')>{{ t('الموظفين (الموارد البشرية)') }}</option>
            </select>
        </div>

        <div>
            <label class="block text-sm font-semibold text-gray-700 mb-1">{{ t('اختر الملف') }} (.xlsx, .csv, .docx, .pdf, .json)</label>
            <input type="file" name="file" accept=".xlsx,.csv,.txt,.docx,.pdf,.json" required class="w-full text-sm text-gray-700 border border-gray-300 rounded-lg p-2 bg-gray-50">
        </div>

        <button type="submit" class="px-5 py-2.5 rounded-lg bg-[#1F2E4A] text-white text-sm font-semibold hover:bg-[#2c3f63] transition">
            {{ t('استيراد الآن') }}
        </button>
    </form>
</div>
@endsection
