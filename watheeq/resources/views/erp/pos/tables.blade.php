@extends('layouts.app')

@section('title', t('خريطة الطاولات والصالات (POS) | وثيق ERP'))

@section('content')
@php $isRestaurant = ($tenant->industry_profile ?? '') === 'restaurant'; @endphp
<div class="space-y-5 font-sans text-xs min-w-0" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
    @if(!$isRestaurant)
        <div class="bg-slate-50 border border-slate-200 text-slate-700 rounded-xl px-4 py-2.5 text-xs font-semibold flex items-center justify-between gap-2 no-print">
            <span>{{ t('ملاحظة: شاشة الطاولات والصالات مخصصة لقطاع المطاعم والمقاهي؛ يمكنك تفعيل ملف نشاط المطعم من لوحة الإدارة لإظهارها في شريط الكاشير.') }}</span>
            <a href="{{ route('erp.pos') }}" class="px-3 py-1 bg-[#1F2E4A] text-white rounded-lg font-bold shrink-0">{{ t('العودة للكاشير') }}</a>
        </div>
    @endif
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm flex flex-wrap justify-between items-center gap-4 no-print">
        <div>
            <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-amber-50 text-amber-800 border border-amber-200">{{ t('المطاعم والمقاهي والضيافة') }}</span>
            <h1 class="text-xl font-black text-[#1F2E4A] mt-1">{{ t('خريطة الطاولات والصالات (Floor & Table Map)') }}</h1>
            <p class="text-xs text-gray-500">{{ t('إدارة الصالات، حالات الطاولات، وربط طلبات الكاشير وتحرير الطاولة تلقائياً عند الدفع') }}</p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <a href="{{ route('erp.pos') }}" class="px-4 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white font-bold rounded-lg shadow-sm">{{ t('شاشة الكاشير (POS)') }}</a>
            <button type="button" onclick="document.getElementById('addTableModal').classList.remove('hidden')" class="px-4 py-2 bg-emerald-700 hover:bg-emerald-800 text-white font-bold rounded-lg shadow-sm">+ {{ t('إضافة طاولة جديدة') }}</button>
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
        <div class="bg-emerald-50 border border-emerald-200 p-4 rounded-xl">
            <span class="text-[11px] font-bold text-emerald-800">{{ t('طاولات متاحة') }}</span>
            <div class="text-2xl font-black text-emerald-900 font-mono mt-1">{{ $tables->where('status', 'available')->count() }}</div>
        </div>
        <div class="bg-amber-50 border border-amber-200 p-4 rounded-xl">
            <span class="text-[11px] font-bold text-amber-800">{{ t('طاولات مشغولة') }}</span>
            <div class="text-2xl font-black text-amber-900 font-mono mt-1">{{ $tables->where('status', 'occupied')->count() }}</div>
        </div>
        <div class="bg-sky-50 border border-sky-200 p-4 rounded-xl">
            <span class="text-[11px] font-bold text-sky-800">{{ t('طاولات محجوزة') }}</span>
            <div class="text-2xl font-black text-sky-900 font-mono mt-1">{{ $tables->where('status', 'reserved')->count() }}</div>
        </div>
    </div>

    @foreach($zones as $zoneName => $zoneTables)
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-4 space-y-3">
            <h2 class="text-sm font-black text-[#1F2E4A] border-b pb-2">{{ $zoneName }} ({{ count($zoneTables) }})</h2>
            <div class="grid grid-cols-1 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-3">
                @foreach($zoneTables as $tbl)
                    @php
                        $cardStyle = match($tbl->status) {
                            'occupied' => 'border-amber-300 bg-amber-50/70',
                            'reserved' => 'border-sky-300 bg-sky-50/70',
                            default => 'border-emerald-300 bg-emerald-50/50',
                        };
                        $badgeStyle = match($tbl->status) {
                            'occupied' => 'bg-amber-600 text-white',
                            'reserved' => 'bg-sky-600 text-white',
                            default => 'bg-emerald-600 text-white',
                        };
                        $statusLabel = match($tbl->status) {
                            'occupied' => t('مشغولة'),
                            'reserved' => t('محجوزة'),
                            default => t('متاحة'),
                        };
                    @endphp
                    <div class="rounded-xl border-2 p-3.5 space-y-2.5 transition min-w-0 {{ $cardStyle }}">
                        <div class="flex justify-between items-center">
                            <span class="text-base font-black text-gray-900 font-mono">{{ $tbl->table_number }}</span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $badgeStyle }}">{{ $statusLabel }}</span>
                        </div>
                        <div class="text-[11px] text-gray-600">
                            {{ t('السعة:') }} <strong class="font-mono">{{ $tbl->capacity }}</strong> {{ t('أشخاص') }}
                            @if((float) ($tbl->current_order_total ?? 0) > 0)
                                · <strong class="font-mono text-[#1F2E4A]">{{ number_format((float) $tbl->current_order_total, 3) }} {{ $tenant->currency ?? 'JOD' }}</strong>
                            @endif
                        </div>
                        <div class="flex gap-1 pt-1">
                            <a href="{{ route('erp.pos', ['table_id' => $tbl->id]) }}" class="flex-1 text-center py-1 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded text-[10px] font-bold">{{ t('فتح طلب') }}</a>
                            <form method="POST" action="{{ route('erp.pos.tables.status', $tbl->id) }}" class="inline">
                                @csrf
                                <input type="hidden" name="status" value="{{ $tbl->status === 'available' ? 'occupied' : ($tbl->status === 'occupied' ? 'reserved' : 'available') }}">
                                <button type="submit" class="px-2 py-1 bg-white hover:bg-gray-100 border rounded text-[10px] font-bold text-gray-700" title="{{ t('تبديل الحالة') }}">↻</button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endforeach
</div>

<div id="addTableModal" class="hidden fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4 no-print">
    <div class="bg-white rounded-2xl max-w-md w-full p-5 shadow-2xl space-y-3" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
        <div class="flex justify-between items-center border-b pb-2">
            <h3 class="font-black text-sm text-[#1F2E4A]">{{ t('إضافة طاولة جديدة') }}</h3>
            <button type="button" onclick="document.getElementById('addTableModal').classList.add('hidden')" class="text-xl font-bold text-gray-400">&times;</button>
        </div>
        <form method="POST" action="{{ route('erp.pos.tables.store') }}" class="space-y-3 text-xs">
            @csrf
            <div>
                <label class="block font-bold mb-1">{{ t('اسم الصالة / القسم') }}</label>
                <input type="text" name="zone" required value="{{ t('الصالة الرئيسية') }}" class="w-full p-2 border rounded-lg bg-gray-50">
            </div>
            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label class="block font-bold mb-1">{{ t('رقم / اسم الطاولة') }}</label>
                    <input type="text" name="name" required placeholder="T-05" class="w-full p-2 border rounded-lg bg-gray-50 font-mono">
                </div>
                <div>
                    <label class="block font-bold mb-1">{{ t('عدد الكراسي') }}</label>
                    <input type="number" name="capacity" min="1" max="50" value="4" required class="w-full p-2 border rounded-lg bg-gray-50 font-mono">
                </div>
            </div>
            <div class="flex justify-end gap-2 pt-2 border-t">
                <button type="button" onclick="document.getElementById('addTableModal').classList.add('hidden')" class="px-4 py-1.5 bg-gray-100 rounded-lg font-bold">{{ t('إلغاء') }}</button>
                <button type="submit" class="px-5 py-1.5 bg-[#1F2E4A] text-white rounded-lg font-bold">{{ t('حفظ الطاولة') }}</button>
            </div>
        </form>
    </div>
</div>
@endsection
