@extends('layouts.app')

@section('title', t('النظام غير مفعّل في باقتك | وثيق ERP'))

@section('content')
<div class="max-w-xl mx-auto my-12 bg-white rounded-3xl border border-gray-200 shadow-sm p-8 text-center space-y-4" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
    <div class="w-16 h-16 mx-auto rounded-2xl bg-amber-100 text-amber-700 flex items-center justify-center text-3xl">🔒</div>
    <h1 class="text-xl font-black text-[#1F2E4A]">{{ t('هذا القسم غير مشمول في باقتك الحالية') }}</h1>
    <p class="text-xs text-gray-600 leading-relaxed">
        {{ t('قسم') }} <strong class="text-[#1F2E4A]">{{ t($moduleName ?? $moduleKey ?? '') }}</strong> {{ t('غير مفعّل حالياً لحساب شركة') }} <strong>{{ $tenant->name ?? '' }}</strong>.
        {{ t('لتفعيل هذا القسم، يرجى التواصل مع إدارة المنصة لترقية باقتك.') }}
    </p>
    <div class="pt-2 flex justify-center gap-3">
        <a href="{{ route('erp.dashboard') }}" class="px-5 py-2.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-xl text-xs font-bold shadow-sm transition">{{ t('العودة للواجهة الرئيسية') }}</a>
    </div>
</div>
@endsection
