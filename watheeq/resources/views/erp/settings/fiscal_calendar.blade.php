@extends('layouts.app')

@section('title', 'الفترات المحاسبية وإقفال السنة المالية | وثيق ERP')

@section('content')
<div class="space-y-5 font-sans text-xs" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

    <div class="bg-white p-4 rounded-xl border border-[#CED4DA] shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-3">
        <div>
            <h1 class="text-lg font-black text-[#1F2E4A]">{{ t('الفترات المحاسبية وإقفال السنة المالية') }}</h1>
            <p class="text-[11px] text-gray-500 mt-0.5">{{ t('إقفال الفترات يمنع أي ترحيل بتاريخ يقع داخلها؛ إقفال السنة يثبّت صافي الربح المرحّل.') }}</p>
        </div>
        <span class="px-2.5 py-1 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A] border border-[#1F2E4A]/20">
            {{ $tenant->name ?? t('المنشأة') }} — {{ $tenant->currency ?? 'JOD' }}
        </span>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">

        <!-- Fiscal years -->
        <div class="lg:col-span-2 bg-white rounded-xl border border-[#CED4DA] shadow-sm p-4 space-y-3">
            <h2 class="text-sm font-black text-[#1F2E4A] border-b border-[#CED4DA] pb-2">{{ t('السنوات المالية') }}</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-right">
                    <thead class="bg-[#1F2E4A] text-white">
                        <tr>
                            <th class="py-2 px-3">{{ t('السنة') }}</th>
                            <th class="py-2 px-3">{{ t('من') }}</th>
                            <th class="py-2 px-3">{{ t('إلى') }}</th>
                            <th class="py-2 px-3">{{ t('الإيرادات') }}</th>
                            <th class="py-2 px-3">{{ t('المصروفات') }}</th>
                            <th class="py-2 px-3">{{ t('صافي الربح') }}</th>
                            <th class="py-2 px-3">{{ t('الحالة') }}</th>
                            <th class="py-2 px-3 text-center">{{ t('إجراء') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#CED4DA]">
                        @forelse($years as $year)
                            @php $tot = $summary[$year->id] ?? ['revenue' => 0, 'expense' => 0, 'net' => 0]; @endphp
                            <tr class="hover:bg-gray-50">
                                <td class="py-2 px-3 font-bold text-gray-800">{{ $year->title }}</td>
                                <td class="py-2 px-3 font-mono text-gray-600">{{ $year->start_date }}</td>
                                <td class="py-2 px-3 font-mono text-gray-600">{{ $year->end_date }}</td>
                                <td class="py-2 px-3 font-mono">{{ number_format($tot['revenue'], 3) }}</td>
                                <td class="py-2 px-3 font-mono">{{ number_format($tot['expense'], 3) }}</td>
                                <td class="py-2 px-3 font-mono font-bold {{ $tot['net'] >= 0 ? 'text-emerald-700' : 'text-rose-700' }}">{{ number_format($tot['net'], 3) }}</td>
                                <td class="py-2 px-3">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $year->status === 'open' ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-200 text-gray-700' }}">
                                        {{ $year->status === 'open' ? t('مفتوحة') : t('مقفلة') }}
                                    </span>
                                </td>
                                <td class="py-2 px-3 text-center">
                                    @if($year->status === 'open')
                                        <form action="{{ route('erp.fiscal.year.close', $year->id) }}" method="POST" onsubmit="return confirm('{{ t('إقفال السنة المالية يمنع أي ترحيل داخلها. متابعة؟') }}')">
                                            @csrf
                                            <button type="submit" class="px-3 py-1 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded font-bold text-[11px]">{{ t('إقفال السنة') }}</button>
                                        </form>
                                    @else
                                        <span class="text-[10px] text-gray-500 font-bold">{{ t('مقفلة') }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="py-6 text-center text-gray-400">{{ t('لا توجد سنوات مالية مسجلة لهذه المنشأة.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- New year & New period -->
        <div class="space-y-4">
            <div class="bg-white rounded-xl border border-[#CED4DA] shadow-sm p-4 space-y-3">
                <h2 class="text-sm font-black text-[#1F2E4A] border-b border-[#CED4DA] pb-2">{{ t('إضافة سنة مالية جديدة') }}</h2>
                <form action="{{ route('erp.fiscal.years.store') }}" method="POST" class="space-y-2">
                    @csrf
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('عنوان السنة المالية') }}</label>
                        <input type="text" name="title" value="{{ old('title', (string) ((int) date('Y') + 1)) }}" required maxlength="60" placeholder="2027" class="w-full p-2 border border-[#CED4DA] rounded-lg bg-[#F8F9FA]">
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block font-bold text-gray-700 mb-1">{{ t('تاريخ البداية') }}</label>
                            <input type="date" name="start_date" value="{{ old('start_date', ((int) date('Y') + 1) . '-01-01') }}" required class="w-full p-2 border border-[#CED4DA] rounded-lg bg-[#F8F9FA] font-mono">
                        </div>
                        <div>
                            <label class="block font-bold text-gray-700 mb-1">{{ t('تاريخ النهاية') }}</label>
                            <input type="date" name="end_date" value="{{ old('end_date', ((int) date('Y') + 1) . '-12-31') }}" required class="w-full p-2 border border-[#CED4DA] rounded-lg bg-[#F8F9FA] font-mono">
                        </div>
                    </div>
                    <button type="submit" class="w-full py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-lg font-bold">{{ t('إنشاء السنة المالية (12 فترة)') }}</button>
                </form>
            </div>

            <div class="bg-white rounded-xl border border-[#CED4DA] shadow-sm p-4 space-y-3">
                <h2 class="text-sm font-black text-[#1F2E4A] border-b border-[#CED4DA] pb-2">{{ t('إضافة فترة محاسبية') }}</h2>
                <form action="{{ route('erp.fiscal.periods.store') }}" method="POST" class="space-y-2">
                    @csrf
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('السنة المالية') }}</label>
                        <select name="fiscal_year_id" required class="w-full p-2 border border-[#CED4DA] rounded-lg bg-[#F8F9FA]">
                            @foreach($years as $year)
                                <option value="{{ $year->id }}">{{ $year->title }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('اسم الفترة') }}</label>
                        <input type="text" name="name" required maxlength="60" placeholder="{{ t('مثال: كانون الثاني 2026') }}" class="w-full p-2 border border-[#CED4DA] rounded-lg bg-[#F8F9FA]">
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block font-bold text-gray-700 mb-1">{{ t('من') }}</label>
                            <input type="date" name="start_date" required class="w-full p-2 border border-[#CED4DA] rounded-lg bg-[#F8F9FA] font-mono">
                        </div>
                        <div>
                            <label class="block font-bold text-gray-700 mb-1">{{ t('إلى') }}</label>
                            <input type="date" name="end_date" required class="w-full p-2 border border-[#CED4DA] rounded-lg bg-[#F8F9FA] font-mono">
                        </div>
                    </div>
                    <button type="submit" class="w-full py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-lg font-bold">{{ t('إنشاء الفترة') }}</button>
                </form>
                @unless($years->count())
                    <p class="text-[11px] text-amber-700">{{ t('أنشئ سنة مالية أولاً من النموذج أعلاه قبل إضافة فترة.') }}</p>
                @endunless
            </div>
        </div>
    </div>

    <!-- Periods -->
    <div class="bg-white rounded-xl border border-[#CED4DA] shadow-sm p-4 space-y-3">
        <h2 class="text-sm font-black text-[#1F2E4A] border-b border-[#CED4DA] pb-2">{{ t('الفترات المحاسبية') }}</h2>
        <div class="overflow-x-auto">
            <table class="w-full text-right">
                <thead class="bg-[#1F2E4A] text-white">
                    <tr>
                        <th class="py-2 px-3">{{ t('الفترة') }}</th>
                        <th class="py-2 px-3">{{ t('من') }}</th>
                        <th class="py-2 px-3">{{ t('إلى') }}</th>
                        <th class="py-2 px-3">{{ t('الحالة') }}</th>
                        <th class="py-2 px-3 text-center">{{ t('إجراء') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#CED4DA]">
                    @forelse($periods as $period)
                        <tr class="hover:bg-gray-50">
                            <td class="py-2 px-3 font-bold text-gray-800">{{ $period->name }}</td>
                            <td class="py-2 px-3 font-mono text-gray-600">{{ $period->start_date }}</td>
                            <td class="py-2 px-3 font-mono text-gray-600">{{ $period->end_date }}</td>
                            <td class="py-2 px-3">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $period->status === 'open' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                                    {{ $period->status === 'open' ? t('مفتوحة') : t('مقفلة') }}
                                </span>
                            </td>
                            <td class="py-2 px-3 text-center">
                                @if($period->status === 'open')
                                    <form action="{{ route('erp.fiscal.periods.close', $period->id) }}" method="POST">
                                        @csrf
                                        <button type="submit" class="px-3 py-1 bg-amber-600 hover:bg-amber-700 text-white rounded font-bold text-[11px]">{{ t('إقفال') }}</button>
                                    </form>
                                @else
                                    <form action="{{ route('erp.fiscal.periods.reopen', $period->id) }}" method="POST">
                                        @csrf
                                        <button type="submit" class="px-3 py-1 bg-gray-600 hover:bg-gray-700 text-white rounded font-bold text-[11px]">{{ t('إعادة فتح') }}</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-6 text-center text-gray-400">{{ t('لا توجد فترات محاسبية مسجلة.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
