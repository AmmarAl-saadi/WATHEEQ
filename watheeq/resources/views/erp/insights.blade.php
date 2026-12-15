@extends('layouts.app')

@section('title', t('لوحة المؤشرات | وثيق ERP'))

@section('content')
@php
    $severityLabels = ['high' => t('عالٍ'), 'medium' => t('متوسط'), 'low' => t('منخفض')];
@endphp
<div class="space-y-6">
    <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
        <h2 class="text-xl font-bold text-[#1F2E4A]">{{ t('لوحة المؤشرات التشغيلية') }}</h2>
        <p class="text-xs text-gray-500">{{ t('مؤشرات محسوبة من دفتر الأستاذ مباشرة، بلا نماذج خارجية، وقابلة لإعادة الحساب') }}</p>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
        @foreach($insights as $insight)
        <div class="bg-white rounded-xl border p-4 shadow-sm
            {{ $insight['severity'] === 'high' ? 'border-rose-300' : ($insight['severity'] === 'medium' ? 'border-amber-300' : 'border-gray-200') }}">
            <div class="flex justify-between items-start mb-2">
                <h3 class="font-bold text-sm text-[#1F2E4A]">{{ $insight['title'] }}</h3>
                <span class="px-2 py-0.5 rounded text-[11px] font-bold
                    {{ $insight['severity'] === 'high' ? 'bg-rose-100 text-rose-800' : ($insight['severity'] === 'medium' ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800') }}">
                    {{ $severityLabels[$insight['severity']] ?? $insight['severity'] }}
                </span>
            </div>
            <p class="text-xs text-gray-600 leading-relaxed">{{ $insight['message'] }}</p>
            <p class="mt-3 text-lg font-mono font-bold text-[#1F2E4A]">{{ number_format($insight['value'], 3) }}</p>
        </div>
        @endforeach
    </div>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b bg-gray-50 font-bold text-sm text-[#1F2E4A]">{{ t('اتجاه المبيعات') }}</div>
        <table class="w-full text-right text-xs">
            <thead class="bg-[#1F2E4A] text-white">
                <tr>
                    <th class="py-2 px-3">{{ t('الشهر') }}</th>
                    <th class="py-2 px-3">{{ t('المبيعات') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($series as $point)
                <tr>
                    <td class="py-2 px-3 font-mono">{{ $point->month_key }}</td>
                    <td class="py-2 px-3 font-mono">{{ number_format($point->total, 3) }}</td>
                </tr>
                @empty
                <tr><td colspan="2" class="py-6 text-center text-gray-400">{{ t('لا توجد مبيعات في الفترة') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
