@extends('layouts.app')

@section('title', 'قائمة التدفقات النقدية | وثيق ERP')

@section('content')
<div class="space-y-6" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
    @include('erp.partials.print_report_header', [
        'reportTitle' => t('قائمة التدفقات النقدية (Cash Flow Statement)'),
        'dateFrom' => $from ?? null,
        'dateTo' => $to ?? null,
    ])
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-4 no-print">
        <div>
            <div class="flex items-center gap-2">
                <a href="{{ route('erp.reports') }}" class="text-xs font-bold text-[#1F2E4A] hover:underline">{{ t('التقارير المالية') }}</a>
                <span class="text-xs text-gray-400">/</span>
                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A]">{{ t('التدفقات النقدية') }}</span>
            </div>
            <h1 class="text-xl font-black text-gray-900 mt-1">{{ t('قائمة التدفقات النقدية (Cash Flow Statement)') }}</h1>
            <p class="text-xs text-gray-500">{{ t('تُبنى من القيود التي حرّكت حسابات الصندوق والبنك فعلياً، ومصنّفة حسب المستند المُنشئ للقيد.') }}</p>
        </div>
        <form method="GET" class="flex flex-wrap items-end gap-2 w-full md:w-auto">
            <div class="min-w-0">
                <label class="block text-[10px] font-bold text-gray-500 mb-1">{{ t('من') }}</label>
                <input type="date" name="from" value="{{ $from }}" class="text-xs p-2 border rounded-lg">
            </div>
            <div class="min-w-0">
                <label class="block text-[10px] font-bold text-gray-500 mb-1">{{ t('إلى') }}</label>
                <input type="date" name="to" value="{{ $to }}" class="text-xs p-2 border rounded-lg">
            </div>
            <button type="submit" class="px-4 py-2 bg-[#1F2E4A] text-white text-xs font-bold rounded-lg">{{ t('تحديث') }}</button>
            <button type="button" onclick="window.print()" class="px-4 py-2 bg-emerald-600 text-white text-xs font-bold rounded-lg">{{ t('طباعة') }}</button>
        </form>
    </div>

    <div class="grid grid-cols-2 md:grid-cols-4 gap-3 print-avoid-break">
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <span class="text-[11px] font-bold text-slate-600">{{ t('رصيد النقدية الافتتاحي') }}</span>
            <h3 class="text-base font-black text-[#1F2E4A] mt-1 font-mono bidi-ltr">{{ number_format($statement['opening'], 3) }}</h3>
        </div>
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <span class="text-[11px] font-bold text-slate-600">{{ t('صافي التغيّر النقدي') }}</span>
            <h3 class="text-base font-black font-mono bidi-ltr {{ $statement['net'] >= 0 ? 'text-emerald-700' : 'text-rose-700' }} mt-1">{{ number_format($statement['net'], 3) }}</h3>
        </div>
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <span class="text-[11px] font-bold text-slate-600">{{ t('رصيد النقدية الختامي') }}</span>
            <h3 class="text-base font-black text-[#1F2E4A] mt-1 font-mono bidi-ltr">{{ number_format($statement['closing'], 3) }}</h3>
        </div>
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <span class="text-[11px] font-bold text-slate-600">{{ t('الفترة') }}</span>
            <h3 class="text-xs font-black text-gray-700 mt-2 font-mono bidi-ltr">{{ $from }} &rarr; {{ $to }}</h3>
        </div>
    </div>

    @foreach([
        ['key' => 'operating', 'title' => t('التدفقات النقدية من الأنشطة التشغيلية'), 'tone' => 'bg-[#1F2E4A]'],
        ['key' => 'investing', 'title' => t('التدفقات النقدية من الأنشطة الاستثمارية'), 'tone' => 'bg-[#343A40]'],
        ['key' => 'financing', 'title' => t('التدفقات النقدية من الأنشطة التمويلية'), 'tone' => 'bg-[#35573E]'],
    ] as $section)
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="{{ $section['tone'] }} text-white px-4 py-3 font-black text-sm flex flex-wrap justify-between gap-2">
            <span>{{ $section['title'] }}</span>
            <span>{{ number_format($statement['totals'][$section['key']] ?? 0, 3) }}</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-start text-xs">
                <tbody class="divide-y divide-gray-100">
                    @forelse($statement[$section['key']] as $row)
                    <tr class="hover:bg-gray-50">
                        <td class="py-2.5 px-4 text-slate-600 w-28"><span class="font-mono bidi-ltr">{{ $row['date'] }}</span></td>
                        <td class="py-2.5 px-4 font-mono text-slate-600 w-28"><span class="bidi-ltr">{{ $row['entry_no'] }}</span></td>
                        <td class="py-2.5 px-4">{{ $row['narration'] }}</td>
                        <td class="py-2.5 px-4 text-end font-mono font-bold {{ $row['amount'] >= 0 ? 'text-emerald-700' : 'text-rose-700' }}"><span class="bidi-ltr">{{ number_format($row['amount'], 3) }}</span></td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="py-6 text-center text-gray-400">{{ t('لا توجد حركة نقدية في هذه الفئة خلال الفترة.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @endforeach

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 flex flex-wrap justify-between gap-2 text-sm font-black text-[#1F2E4A]">
        <span>{{ t('صافي التغيّر في النقدية خلال الفترة') }}</span>
        <span>{{ number_format($statement['net'], 3) }}</span>
    </div>
</div>
@endsection
